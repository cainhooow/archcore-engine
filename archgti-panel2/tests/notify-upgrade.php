<?php
// Migração da tabela de avisos 1 → 2 sobre a forma publicada em produção (sem in_app, com linhas). Dentro do laboratório.
require '/var/www/html/wp-load.php';
use ArchGTi\Panel2\Notifications as N;
global $wpdb; N::install(); $t = N::table(); $f = 0; $ok = function ($n, $c) use (&$f) { echo ($c ? 'ok   ' : 'FAIL '), $n, "\n"; if (!$c) $f++; };
$wpdb->query("ALTER TABLE $t DROP COLUMN in_app"); update_option('archpanel2_notify_schema', '1');
$wpdb->query("INSERT INTO $t (user_id,event_key,category,priority,title,body,link,created_at) VALUES (1,'qa:antiga','pedidos',2,'antiga','','',UTC_TIMESTAMP())");
N::install();
$ok('coluna in_app criada', (bool) $wpdb->get_var("SHOW COLUMNS FROM $t LIKE 'in_app'"));
$ok('linha antiga continua visível no painel', $wpdb->get_var("SELECT in_app FROM $t WHERE event_key='qa:antiga'") === '1');
$ok('esquema marcado como 2', get_option('archpanel2_notify_schema') === '2');
$wpdb->query("DELETE FROM $t WHERE event_key='qa:antiga'"); echo $f ? "$f falha(s)\n" : "tudo ok\n"; exit($f ? 1 : 0);
