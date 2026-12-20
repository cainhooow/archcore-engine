<?php
/* MUNDO-210 (achado R4): um pedido de troca em aberto não some atrás de 399/400/401 casos resolvidos mais novos. Só no laboratório; apaga o que cria. */
require '/var/www/html/wp-load.php';
use ArchGTi\Panel2\Returns as R;
wp_set_current_user(1);
$made = []; $fail = 0;
$make = static function (string $status, string $protocol) use (&$made) {
    $o = wc_create_order(); $o->update_meta_data(R::META, [['id' => 1, 'created' => time(), 'protocol' => $protocol, 'type' => 'troca', 'status' => $status]]);
    $o->set_status('completed'); $o->save(); $made[] = $o->get_id();
};
add_filter('pre_wp_mail', '__return_true'); $make('received', 'QA-ABERTO-' . time()); $open = $made[0];
for ($i = 1; $i <= 401; $i++) { $make('resolved', 'QA-OK-' . $i); if ($i < 399) continue;
    $req = new WP_REST_Request('GET', '/archpanel/v2/r/pos-venda'); $req->set_param('search', 'QA-ABERTO'); $res = rest_do_request($req);
    $total = $res->get_data()['total'] ?? ('HTTP ' . $res->get_status());
    $ok = $total === 1; $fail += !$ok; echo ($ok ? 'ok  ' : 'FALHA') . " resolvidos=$i encontrados=$total\n";
}
foreach ($made as $id) if ($o = wc_get_order($id)) $o->delete(true);
echo $fail ? "falhou\n" : "tudo ok\n";
