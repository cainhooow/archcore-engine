<?php
// Contrato de MM_IDENTITY_KEY. Uso: php key-contract.php <cenario>   (cada cenário em processo próprio, pois constantes não se redefinem)
declare(strict_types=1);
$root = dirname(__DIR__, 2); require $root . '/engine/vendor/autoload.php';
$db = []; function get_option($k, $d = false) { global $db; return $db[$k] ?? $d; } function update_option($k, $v, $a = null) { global $db; $db[$k] = $v; return true; }
require_once $root . '/connector/External.php';
class_exists('MundoMasculino\Identity\Wp\Connector', false) || eval('namespace MundoMasculino\Identity\Wp; final class Connector { const OPT_SECRET="mm_identity_secret"; }');
use MundoMasculino\Identity\Wp\External as X;
$sc = $argv[1] ?? ''; $state = sys_get_temp_dir() . '/mmkey-' . getmypid() . '.json'; $file = getenv('MMKEY_STATE');
$ok = function (string $n, bool $c): void { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$c) exit(1); };
$GLOBALS['db']['mm_identity_secret'] = 'db-secret-value-0123456789abcdef';
if ($sc === 'seal') { // com chave
    define('MM_IDENTITY_KEY', 'k-' . str_repeat('a', 40)); X::save(true, 'cid', 'google-secret'); file_put_contents($file, json_encode($GLOBALS['db']));
    $ok('com chave: segredo selado abre e configured()', X::configured()); $ok('segredo nunca em texto no banco', !str_contains(json_encode($GLOBALS['db']), 'google-secret'));
} else {
    $GLOBALS['db'] = json_decode(file_get_contents($file), true);
    if ($sc === 'nokey') { $ok('chave removida depois de selar: não abre', !X::secretReadable()); $ok('chave removida: configured()=false e enabled desligado', !X::configured()); }
    if ($sc === 'wrongkey') { define('MM_IDENTITY_KEY', 'other-' . str_repeat('b', 40)); $ok('chave errada: não abre', !X::secretReadable()); $ok('chave errada: configured()=false', !X::configured()); }
    if ($sc === 'samekey') { define('MM_IDENTITY_KEY', 'k-' . str_repeat('a', 40)); $ok('mesma chave (restauração com backup da chave): abre', X::secretReadable() && X::configured()); }
    if ($sc === 'dbrestored-nokey-config') { $GLOBALS['db']['mm_identity_google'] = ['on' => true, 'cid' => 'cid', 'sec' => '']; $ok('sem segredo e sem chave: não configurado', !X::configured()); }
    if ($sc === 'fresh-nokey') { $GLOBALS['db'] = ['mm_identity_secret' => 'x']; X::save(true, 'cid', 'novo'); $ok('primeira configuração sem MM_IDENTITY_KEY: recusada (configured=false)', !X::configured()); }
}
