<?php
// MUNDO-38: quantity wording on the product page. Lab only: creates and removes its own products.
$_SERVER["HTTP_HOST"] = "172.25.0.3"; require_once "/var/www/html/wp-load.php";
if (!preg_match('/^(127\.|10\.|172\.|192\.168\.)/', (string) wp_parse_url(home_url(), PHP_URL_HOST))) { fwrite(STDERR, "FAIL lab only\n"); exit(1); }
$fails = 0; $ok = static function ($n, $c) use (&$fails) { echo ($c ? 'ok   ' : 'FAIL '), $n, "\n"; if (!$c) $fails++; };
$before = get_option(AGCE_STOCK_QTY_OPTION, null); delete_option(AGCE_STOCK_QTY_OPTION);
$make = static function ($manage, $qty, $status = 'instock') { $p = new WC_Product_Simple(); $p->set_name('QA estoque'); $p->set_regular_price('10'); $p->set_manage_stock($manage); if ($manage) $p->set_stock_quantity($qty); $p->set_stock_status($status); $p->save(); return wc_get_product($p->get_id()); };
$one = $make(true, 1); $many = $make(true, 7); $free = $make(false, 0); $gone = $make(true, 0, 'outofstock');
$ok('uma unidade no singular', ($one->get_availability()['availability'] ?? '') === '1 unidade disponível');
$ok('várias no plural', ($many->get_availability()['availability'] ?? '') === '7 unidades disponíveis');
$ok('sem controle de estoque não inventa número', !preg_match('/\d/', (string) $free->get_availability()['availability']));
$ok('esgotado não mostra quantidade', null === agce_stock_qty_text($gone));
$purged = []; add_action('litespeed_purge_post', static function ($id) use (&$purged) { $purged[] = (int) $id; });
wc_update_product_stock($many, 6);
$ok('mudar só a quantidade limpa o cache da página', in_array($many->get_id(), $purged, true));
wc_update_product_stock($many, 7);
$ok('a linha impressa traz o texto', str_contains(wc_get_stock_html($many), '7 unidades disponíveis'));
update_option(AGCE_STOCK_QTY_OPTION, '0');
$ok('desligado pelo lojista: nada é impresso', wc_get_stock_html($many) === '');
foreach ([$one, $many, $free, $gone] as $p) $p->delete(true);
null === $before ? delete_option(AGCE_STOCK_QTY_OPTION) : update_option(AGCE_STOCK_QTY_OPTION, $before);
echo $fails ? "$fails falha(s)\n" : "tudo ok\n"; exit($fails ? 1 : 0);
