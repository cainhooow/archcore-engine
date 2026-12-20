<?php
/* MUNDO-139: restaurar não toca em documento de construtor nem na hierarquia da página. Só no laboratório; apaga o que cria. */
require '/var/www/html/wp-load.php';
wp_set_current_user(1); $fail = 0; $made = [];
$ok = static function (string $n, bool $c, string $x = '') use (&$fail) { $fail += !$c; echo ($c ? 'ok   ' : 'FALHA ') . $n . ($c ? '' : " $x") . "\n"; };
$call = static function (string $method, string $path, array $body = []) {
    $r = new WP_REST_Request($method, '/archpanel/v2' . strtok($path, '?')); parse_str((string) parse_url($path, PHP_URL_QUERY), $q); foreach ($q as $k => $v) $r->set_param($k, $v);
    if ($body) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r); return [$res->get_status(), $res->get_data()];
};
$page = static function (array $a) use (&$made) { $id = wp_insert_post($a + ['post_type' => 'page', 'post_status' => 'draft']); $made[] = $id; return $id; };
$parent = $page(['post_title' => 'QA mãe']);
$child = $page(['post_title' => 'QA filha', 'post_content' => 'um', 'post_parent' => $parent, 'menu_order' => 3]);
wp_update_post(['ID' => $child, 'post_content' => 'dois']); wp_update_post(['ID' => $child, 'post_content' => 'três']);
$revs = wp_get_post_revisions($child); $old = array_values(array_filter($revs, static fn($r) => $r->post_content === 'dois'))[0];
[, $list] = $call('GET', "/r/paginas/$child/revisoes?revision={$old->ID}");
[$s] = $call('POST', "/r/paginas/$child/revisoes", ['revision' => $old->ID, 'version' => $list['version'], 'selectedVersion' => $list['selectedVersion'], 'confirm' => true]);
clean_post_cache($child); $p = get_post($child);
$ok('restaura o conteúdo', $s === 200 && $p->post_content === 'dois', "$s");
$ok('mantém a página-mãe, a ordem e o tipo', (int) $p->post_parent === $parent && (int) $p->menu_order === 3 && $p->post_type === 'page');
$built = $page(['post_title' => 'QA construtor', 'post_content' => 'um']);
wp_update_post(['ID' => $built, 'post_content' => 'dois']);
update_post_meta($built, '_elementor_edit_mode', 'builder'); update_post_meta($built, '_elementor_data', wp_slash('[{"id":"qa","elType":"section"}]'));
$before = get_post_meta($built, '_elementor_data', true);
$rev = array_values(wp_get_post_revisions($built))[0];
[, $list] = $call('GET', "/r/paginas/$built/revisoes?revision={$rev->ID}");
[$s] = $call('POST', "/r/paginas/$built/revisoes", ['revision' => $rev->ID, 'version' => $list['version'] ?? '', 'selectedVersion' => $list['selectedVersion'] ?? '', 'confirm' => true]);
clean_post_cache($built);
$ok('documento de construtor: restauração indisponível', ($list['restorable'] ?? null) === false && $s === 409, "$s");
$ok('documento de construtor intacto', get_post($built)->post_content === 'dois' && get_post_meta($built, '_elementor_data', true) === $before);
foreach ($made as $id) wp_delete_post($id, true);
echo $fail ? "falhou\n" : "tudo ok\n";
