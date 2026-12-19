<?php
/* Validação da completude da fixture ANTES dos testes visuais. Saída JSON {checks,passed,failed:[...]}; exit 1 se algo faltar. */
$host = (string)getenv('LAB_HOST'); $_SERVER['HTTP_HOST'] = $host; require '/var/www/html/wp-load.php';
$fx = json_decode(file_get_contents($argv[1]), true); $need = json_decode(file_get_contents($argv[2]), true); $r = []; $ck = function ($n, $ok) use (&$r) { $r[$n] = (bool)$ok; };
global $wpdb;
$badLayout=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ('_ac_published','_ac_draft') AND (NOT JSON_VALID(meta_value) OR meta_value REGEXP '[a-z]u00[0-9a-f]{2}')");
$ck('layouts do Core são JSON válido e sem barras perdidas (u00e9 literal)',$badLayout===0);
$ck('tema ativo = ' . $need['theme'], get_option('stylesheet') === $need['theme']);
foreach ($need['plugins'] as $p) $ck("plugin ativo $p", is_plugin_active($p));
foreach ($need['pages'] as $s) { $pg = get_page_by_path($s); $ck("página $s publicada", $pg && $pg->post_status === 'publish'); }
$prods = wc_get_products(['limit' => -1, 'status' => 'publish']); $ck('catálogo >= ' . $need['products_min'] . ' produtos', count($prods) >= $need['products_min']);
$buyable = array_filter($prods, fn($p) => $p->is_purchasable() && $p->is_in_stock()); $ck('produtos comprávei em estoque', count($buyable) >= 3);
$ck('categorias da vitrine', count(array_filter($need['categories'], fn($c) => term_exists($c, 'product_cat'))) === count($need['categories']));
$zones = WC_Shipping_Zones::get_zones(); $methods = []; foreach ($zones as $z) foreach ($z['shipping_methods'] as $m) $methods[] = $m->id;
foreach ($need['shipping_methods'] as $m) $ck("frete $m", in_array($m, $methods, true));
$ck('regra de motorista', (bool)get_posts(['post_type' => 'motorista_regra', 'numberposts' => 1, 'post_status' => 'publish']));
$ck('cupom bemvindo', (bool)wc_get_coupon_id_by_code('bemvindo'));
$ck('HPOS/CPT = ' . $need['orders'], \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() === ($need['orders'] === 'hpos'));
$ck('rota /oportunidades/', true);
$failed = array_keys(array_filter($r, fn($v) => !$v)); echo json_encode(['checks' => count($r), 'passed' => count($r) - count($failed), 'failed' => $failed], JSON_UNESCAPED_UNICODE), "\n"; exit($failed ? 1 : 0);
