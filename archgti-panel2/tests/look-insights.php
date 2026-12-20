<?php
// MUNDO-169 (laboratório): php tests/look-insights.php dentro do contêiner. Cria dados sintéticos e apaga no fim.
$_SERVER['HTTP_HOST'] = 'localhost'; require '/var/www/html/wp-load.php';
\ArchGTi\Panel2\Registry::load();
wp_set_current_user((int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0]);
$fail = 0; $t = static function (string $n, bool $ok) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; };
$saved = get_option('archcore_vitrine'); $made = []; $orders = []; $terms = [];
try {
    $product = static function (string $name, int $cat) use (&$made) { $p = new WC_Product_Simple(); $p->set_name($name); $p->set_status('publish'); $p->set_regular_price('50'); $p->set_category_ids([$cat]); $p->save(); $made[] = $p->get_id(); return $p->get_id(); };
    foreach (['a', 'b'] as $k) $terms[$k] = wp_insert_term('QA sug ' . $k . uniqid(), 'product_cat')['term_id'];
    $shirt = $product('QA camisa', $terms['a']); $trousers = $product('QA calça', $terms['b']); $same = $product('QA outra camisa', $terms['a']);
    foreach (['completed', 'completed', 'cancelled'] as $status) { $o = wc_create_order(); foreach ([$shirt, $trousers, $same] as $id) $o->add_product(wc_get_product($id), 1); $o->calculate_totals(); $o->set_status($status); $o->save(); $orders[] = $o; }
    delete_option('archcore_vitrine');
    // Coleções com todos os recursos: aprovar uma sugestão não pode alterar nada do que já existe.
    $class = 'ArchGTi\\MundoM\\Core\\Layout\\Collections'; $day = static fn(int $d) => wp_date('Y-m-d\\TH:i', time() + $d * DAY_IN_SECONDS);
    $seed = $class::replace(['schema' => $class::SCHEMA, 'features' => $class::FEATURES, 'collections' => [
        ['slug' => 'qa-fixa', 'title' => 'QA fixa', 'products' => [$same], 'fill' => 'recent'],
        ['slug' => 'qa-periodo', 'title' => 'QA período', 'products' => [$same], 'from' => $day(-1), 'until' => $day(5), 'repeat' => 'yearly', 'draft' => true],
        ['slug' => 'qa-look', 'title' => 'QA look', 'products' => [$same, $shirt], 'swaps' => [$trousers]]]]);
    $before = $class::all();
    $t('coleções de partida gravadas', !is_wp_error($seed) && count($before) === 3);
    archpanel2_look_draft($shirt, $trousers);
    $t('aprovar sugestão preserva as coleções existentes', array_slice($class::all(), 0, 3) === $before && count($class::all()) === 4);
    delete_option('archcore_vitrine');
    $sug = archpanel2_look_suggestions([], archpanel2_look_orders(180));
    $key = min($shirt, $trousers) . '-' . max($shirt, $trousers);
    $t('par comprado junto é sugerido, só pedidos pagos contam', ($sug[$key][2] ?? 0) === 2);
    $t('mesma categoria não é sugerida', !isset($sug[min($shirt, $same) . '-' . max($shirt, $same)]));
    $res = archpanel2_look_draft($shirt, $trousers);
    $c = \ArchGTi\MundoM\Core\Layout\Collections::find('sugestao-' . $shirt . '-' . $trousers);
    $t('aprovação cria só rascunho, invisível na loja', !is_wp_error($res) && !empty($c['draft']) && \ArchGTi\MundoM\Core\Layout\Collections::ids($c['slug']) === []);
    $t('rascunho repetido é recusado', is_wp_error(archpanel2_look_draft($shirt, $trousers)));
    $t('par que já está num look deixa de ser sugerido', !isset(archpanel2_look_suggestions(\ArchGTi\MundoM\Core\Layout\Collections::all(), archpanel2_look_orders(180))[$key]));
    $perf = archpanel2_look_performance([$c], archpanel2_look_orders(90))[0];
    $t('desempenho conta pedidos pagos com duas peças', $perf['orders'] === 2 && $perf['units'] === 4 && abs($perf['revenue'] - 200) < 0.01);
} finally {
    foreach ($orders as $o) $o->delete(true);
    foreach ($made as $id) wc_get_product($id)?->delete(true);
    foreach ($terms as $term) wp_delete_term($term, 'product_cat');
    $saved === false ? delete_option('archcore_vitrine') : update_option('archcore_vitrine', $saved, false);
}
echo $fail ? "FAIL $fail\n" : "tudo ok\n"; exit($fail ? 1 : 0);
