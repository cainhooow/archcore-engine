<?php
// Troca {{HOST}} pelo endereço do laboratório preservando valores serializados (posts, metadados e opções). Só em laboratório.
if (PHP_SAPI !== 'cli' || getenv('AG_LAB') !== '1') exit("recusado\n");
define('WP_USE_THEMES', false); require '/var/www/html/wp-load.php';
global $wpdb; $to = $argv[1]; $n = 0;
$rep = function ($v) use (&$rep, $to) { if (is_string($v)) { $u = maybe_unserialize($v); if ($u !== $v || (is_string($v) && preg_match('/^[aOsbidN][:;]/', $v))) { return is_string($u) ? str_replace('{{HOST}}', $to, $u) : maybe_serialize($rep($u)); } return str_replace('{{HOST}}', $to, $v); } if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = $rep($x); return $v; } if (is_object($v)) { foreach (get_object_vars($v) as $k => $x) $v->$k = $rep($x); return $v; } return $v; };
foreach ([['posts', 'ID', 'post_content'], ['posts', 'ID', 'post_excerpt'], ['posts', 'ID', 'guid'], ['postmeta', 'meta_id', 'meta_value'], ['options', 'option_id', 'option_value'], ['termmeta', 'meta_id', 'meta_value']] as [$t, $id, $c]) {
    foreach ($wpdb->get_results("SELECT $id i, $c v FROM {$wpdb->$t} WHERE $c LIKE '%{{HOST}}%'") as $r) {
        $new = $rep($r->v); if ($new !== $r->v) { $wpdb->update($wpdb->$t, [$c => $new], [$id => $r->i]); $n++; }
    }
}
$left = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%{{HOST}}%'") + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_content LIKE '%{{HOST}}%'");
echo json_encode(['rehost' => $n, 'restantes' => $left]), "\n"; exit($left ? 1 : 0);
