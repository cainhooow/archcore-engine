<?php
declare(strict_types=1);
/* Carregador do motor sem Composer (testes e CLI). Em produção o vendor/ do pacote registra o mesmo mapa PSR-4. */
require_once __DIR__ . '/../src/Contracts.php';
foreach (['Passwords', 'RateLimiter', 'SecretBox', 'Permissions', 'ProfileSchema', 'Mfa', 'Engine', 'MemoryStore', 'PdoStore'] as $f) require_once __DIR__ . '/../src/' . $f . '.php';
foreach (array_merge(glob(__DIR__ . '/../src/*.php') ?: [], glob(__DIR__ . '/../src/*/*.php') ?: []) as $f) require_once $f;
if (is_file(__DIR__ . '/../vendor/autoload.php')) require_once __DIR__ . '/../vendor/autoload.php';
/** PDO dos testes: MariaDB real se MMID_DSN estiver definido (tabelas recriadas), senão SQLite em memória. */
function mmid_pdo(): PDO {
    if (!($dsn = getenv('MMID_DSN'))) return new PDO('sqlite::memory:');
    $db = new PDO($dsn, 'root', getenv('MMID_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ($db->query("SHOW TABLES LIKE 'mmid\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $db->exec("DROP TABLE `$t`");
    return $db;
}

/** Armazenamento dos testes de concorrência: WpdbStore dentro do WordPress (MMID_WP=caminho do wp-load.php) ou PdoStore em MariaDB/SQLite. $reset recria tabelas (só o orquestrador). */
function mmid_store(bool $reset = false): \MundoMasculino\Identity\Store {
    if ($wp = getenv('MMID_WP')) {
        if (!defined('ABSPATH')) { define('WP_USE_THEMES', false); require_once $wp; }
        require_once dirname(__DIR__, 2) . '/connector/WpdbStore.php'; $s = new \MundoMasculino\Identity\Wp\WpdbStore($GLOBALS['wpdb']); if ($reset) { $s->install(); foreach (\MundoMasculino\Identity\Schema::TABLES as $t) $GLOBALS['wpdb']->query('DELETE FROM `' . $GLOBALS['wpdb']->prefix . 'mmid_' . $t . '`'); } return $s;
    }
    if ($reset) $db = mmid_pdo(); else $db = getenv('MMID_DSN') ? new PDO(getenv('MMID_DSN'), 'root', getenv('MMID_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) : mmid_pdo();
    $s = new \MundoMasculino\Identity\PdoStore($db); if ($reset) $s->install(); return $s;
}
