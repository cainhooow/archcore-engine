<?php
// MUNDO-160: frequência do resumo, aparelhos, teste, revogação e separação do marketing. Dentro do laboratório.
require '/var/www/html/wp-load.php';
use ArchGTi\Panel2\Notifications as N;
use ArchGTi\Panel2\Push;
$fails = 0; $ok = static function (string $n, bool $c) use (&$fails) { echo ($c ? 'ok   ' : 'FAIL '), $n, "\n"; if (!$c) $fails++; };
global $wpdb; N::install(); $sent = [];
add_filter('pre_http_request', static function ($p, $a, $u) use (&$sent) { $sent[] = $u; return ['response' => ['code' => 201], 'body' => '', 'headers' => [], 'cookies' => []]; }, PHP_INT_MAX, 3);
$uid = (int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0]; wp_set_current_user($uid);
delete_user_meta($uid, 'archpanel2_push'); delete_transient('ap2_push_test_' . $uid);
$post = static function (array $b) { $r = new WP_REST_Request('POST'); $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($b)); return $r; };
$marketing = static fn() => wp_json_encode($wpdb->get_results("SELECT meta_key,meta_value FROM {$wpdb->usermeta} WHERE user_id=$uid AND meta_key NOT LIKE 'archpanel2\\_%' AND (meta_key LIKE '%consent%' OR meta_key LIKE 'agme%' OR meta_key LIKE 'agco%')"));
$before = $marketing();
$base = ['in_app' => true, 'push' => true, 'muted' => [], 'min_priority' => 1, 'quiet' => false, 'quiet_from' => '22:00', 'quiet_to' => '07:00', 'low_stock' => 2];
$count = static fn(string $k) => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . N::table() . ' WHERE user_id=%d AND event_key=%s', $uid, $k));
foreach (['diario', 'semanal', 'nunca'] as $choice) {
    N::savePreferences($post($base + ['summary' => $choice]));
    foreach (['diario', 'semanal'] as $freq) { $k = "qa:$choice:$freq:" . time(); N::deliver($k, ['category' => 'resumo', 'priority' => 1, 'title' => 'QA', 'summary' => $freq]); $ok("resumo $freq com preferência $choice", $count($k) === ($choice === $freq ? 1 : 0)); }
}
$ok('frequência inválida é recusada', is_wp_error(N::savePreferences($post($base + ['summary' => 'hora']))));
$key = rtrim(strtr(base64_encode("\x04" . str_repeat("\x01", 64)), '+/', '-_'), '=');
$pair = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); $ec = openssl_pkey_get_details($pair)['ec'];
$key = rtrim(strtr(base64_encode("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');
$auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
$s = Push::subscribe($post(['endpoint' => 'https://fcm.googleapis.com/qa/prefs', 'keys' => ['p256dh' => $key, 'auth' => $auth], 'label' => 'Celular QA']));
$ok('aparelho autorizado aparece na lista sem expor endereço', !is_wp_error($s) && count($s['devices']) === 1 && !str_contains(wp_json_encode($s), 'fcm.googleapis'));
$ok('endereço fora dos serviços de push é recusado', is_wp_error(Push::subscribe($post(['endpoint' => 'https://example.invalid/x', 'keys' => ['p256dh' => $key, 'auth' => $auth]]))));
$t = Push::test(); $ok('teste envia só para o aparelho da conta', !is_wp_error($t) && $t['sent'] === 1 && $sent === ['https://fcm.googleapis.com/qa/prefs']);
$ok('teste repetido é limitado', is_wp_error(Push::test()));
$r = new WP_REST_Request('DELETE'); $r->set_param('id', $s['devices'][0]['id']); $after = Push::revoke($r); delete_transient('ap2_push_test_' . $uid); $sent = []; $t = Push::test();
$ok('aparelho revogado sai da lista e não recebe mais', $after['devices'] === [] && $t['sent'] === 0 && $sent === []);
$ok('preferências e aparelhos não tocam consentimento de marketing', $marketing() === $before);
$wpdb->query($wpdb->prepare('DELETE FROM ' . N::table() . " WHERE user_id=%d AND event_key LIKE 'qa:%%'", $uid)); delete_user_meta($uid, 'archpanel2_notify');
echo $fails ? "$fails falha(s)\n" : "tudo ok\n"; exit($fails ? 1 : 0);
