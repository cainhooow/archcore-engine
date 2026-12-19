<?php
/* Exclusão durável (MUNDO-229) no WordPress real: MariaDB, HPOS ou CPT (EXPECT_STORAGE=hpos|cpt), identidades sintéticas. Uso: php lab-purge.php  |  php lab-purge.php worker <ids> */
define('WP_USE_THEMES', false); require '/var/www/html/wp-load.php';
use MundoMasculino\Identity\Wp\Connector as K; use MundoMasculino\Identity\Engine;
$d = WP_PLUGIN_DIR . '/account-manager'; require_once $d . '/engine/vendor/autoload.php';
foreach (['WpdbStore', 'Account', 'Mfa', 'External', 'Connector'] as $f) require_once $d . '/connector/' . $f . '.php';
K::store()->install(); $e = K::engine(); $s = K::store(); global $wpdb;
$mk = function (string $tag) use ($e, $s): array {
    $uid = wp_insert_user(['user_login' => 'syn-' . $tag, 'user_pass' => wp_generate_password(20), 'user_email' => "syn-$tag@example.invalid", 'role' => 'customer', 'first_name' => 'Sintetico', 'last_name' => strtoupper($tag)]);
    update_user_meta($uid, 'billing_email', "syn-$tag@example.invalid"); update_user_meta($uid, 'billing_first_name', 'Sintetico'); update_user_meta($uid, 'billing_phone', '11900000000');
    $r = $e->register("syn-$tag@example.invalid", 'senha-longa-123', []); $acc = (string)$s->find('accounts', ['email' => "syn-$tag@example.invalid"])['id'];
    $s->insert('links', ['account_id' => $acc, 'provider' => 'wordpress', 'external_id' => (string)$uid]);
    $o = wc_create_order(['customer_id' => $uid, 'status' => 'completed']); $o->set_billing_email("syn-$tag@example.invalid"); $o->set_billing_first_name('Sintetico'); $o->set_billing_address_1('Rua Sintetica 1'); $o->save();
    return ['uid' => $uid, 'acc' => $acc, 'oid' => $o->get_id(), 'email' => "syn-$tag@example.invalid"];
};
$age = fn(string $acc) => $s->update('accounts', ['id' => $acc], ['pending_deletion_at' => time() - Engine::DELETION_GRACE - 10]);
$st = fn(string $acc) => (string)$s->find('accounts', ['id' => $acc])['status'];
$erasedEvents = fn(string $acc) => count(array_filter($s->all('audit', ['account_id' => $acc]), fn($r) => $r['event'] === 'account.erased'));
$unlock = fn() => $wpdb->delete($wpdb->options, ['option_name' => K::PURGE_LOCK]);
if (($argv[1] ?? '') === 'worker') {   // processo concorrente: eraser lento para ampliar a janela
    add_filter('wp_privacy_personal_data_erasers', function ($x) { $x['mm-slow'] = ['eraser_friendly_name' => 'slow', 'callback' => function () { usleep(1500000); return ['items_removed' => 0, 'items_retained' => 0, 'messages' => [], 'done' => true]; }]; return $x; });
    while (microtime(true) < (float)$argv[2]) usleep(500);
    echo 'n=', K::purge(), "\n"; exit;
}
$fail = 0; $n = 0; $ck = function (string $m, bool $ok) use (&$fail, &$n) { $n++; if (!$ok) { $fail++; echo "FAIL $m\n"; } else echo "PASS $m\n"; };
$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
$ck('armazenamento do laboratório é ' . getenv('EXPECT_STORAGE'), ($hpos ? 'hpos' : 'cpt') === getenv('EXPECT_STORAGE'));
$GLOBALS['mm_calls'] = ['fail' => 0, 'pages' => 0]; $GLOBALS['mm_fail'] = false; $GLOBALS['mm_wpfail'] = false;
add_filter('wp_privacy_personal_data_erasers', function ($x) {
    $x['mm-flaky'] = ['eraser_friendly_name' => 'flaky', 'callback' => function ($email, $page) { $GLOBALS['mm_calls']['fail']++; if ($GLOBALS['mm_fail']) return false; return ['items_removed' => 0, 'items_retained' => 0, 'messages' => [], 'done' => true]; }];
    $x['mm-pages'] = ['eraser_friendly_name' => 'pages', 'callback' => function ($email, $page) { $GLOBALS['mm_calls']['pages']++; return ['items_removed' => 1, 'items_retained' => 0, 'messages' => [], 'done' => $page >= ($GLOBALS['mm_pages'] ?? 1)]; }];
    return $x;
}, 99);
$GLOBALS['mm_pages'] = 1;
// S1 fluxo normal: pedidos preservados, dados pessoais do usuário apagados, motor erased só no fim
$a = $mk('a'); $e->requestDeletion($a['acc']); $ck('S1 antes da carência nada acontece', K::purge() === 0 && $st($a['acc']) === 'pending_deletion');
$age($a['acc']); $ck('S1 purga conclui 1 conta', K::purge() === 1); $u = get_userdata($a['uid']);
$ck('S1 motor erased e vínculo comercial mantido', $st($a['acc']) === 'erased' && (bool)$s->find('links', ['account_id' => $a['acc'], 'provider' => 'wordpress']));
$ck('S1 usuário WordPress anonimizado e sem sessões', $u->user_email === 'erased+' . $a['uid'] . '@invalid' && $u->display_name === 'Cliente removido' && $u->first_name === '' && (int)count(\WP_Session_Tokens::get_instance($a['uid'])->get_all()) === 0);
$ck('S1 dados de cobrança do usuário (meta) apagados pelo apagador do Woo', (string)get_user_meta($a['uid'], 'billing_phone', true) === '' && (string)get_user_meta($a['uid'], 'billing_email', true) === '');
$o = wc_get_order($a['oid']); $ck('S1 pedido preservado com dados fiscais (retenção legal)', $o && $o->get_billing_email() === $a['email'] && $o->get_billing_address_1() === 'Rua Sintetica 1' && $o->get_customer_id() === $a['uid']);
$ck('S1 meta de cursor removida', get_user_meta($a['uid'], '_mm_purge_cursor', true) === '');
// S2 apagador falho: conta fica em purging, nunca erased; depois recupera
$b = $mk('b'); $e->requestDeletion($b['acc']); $age($b['acc']); $GLOBALS['mm_fail'] = true; $r = K::purge();
$ck('S2 apagador falho: 0 concluídas, conta em purging, usuário ainda não anonimizado', $r === 0 && $st($b['acc']) === 'purging' && get_userdata($b['uid'])->user_email === $b['email']);
$GLOBALS['mm_fail'] = false; $ck('S2 próxima execução retoma e conclui', K::purge() === 1 && $st($b['acc']) === 'erased' && $erasedEvents($b['acc']) === 1);
// S3 paginação longa com cursor persistido (orçamento de 50 páginas por execução)
$c = $mk('c'); $e->requestDeletion($c['acc']); $age($c['acc']); $GLOBALS['mm_pages'] = 120; $GLOBALS['mm_calls']['pages'] = 0;
$r1 = K::purge(); $cur1 = json_decode((string)get_user_meta($c['uid'], '_mm_purge_cursor', true), true);
$ck('S3 execução 1 para no orçamento com cursor salvo e conta em purging', $r1 === 0 && $st($c['acc']) === 'purging' && is_array($cur1));
$r2 = K::purge(); $r3 = K::purge();
$ck('S3 conclui em até 3 execuções, 120 páginas processadas sem repetir páginas', $r2 + $r3 === 1 && $st($c['acc']) === 'erased' && $GLOBALS['mm_calls']['pages'] === 120);
$GLOBALS['mm_pages'] = 1;
// S4 falha na atualização do usuário no banco
$f = $mk('f'); $e->requestDeletion($f['acc']); $age($f['acc']); $blk = function ($q) { return strpos($q, 'UPDATE `' . $GLOBALS['wpdb']->users . '`') === 0 ? 'SELECT * FROM mm_tabela_inexistente_xyz' : $q; }; add_filter('query', $blk);
$r = K::purge(); remove_filter('query', $blk);
$ck('S4 falha ao gravar o usuário: conta segue em purging, não erased', $r === 0 && $st($f['acc']) === 'purging');
$ck('S4 retomada conclui', K::purge() === 1 && $st($f['acc']) === 'erased');
// S5 cancelamento
$g = $mk('g'); $e->requestDeletion($g['acc']); $ck('S5 cancelar antes da carência restaura', $e->cancelDeletion($g['acc']) && K::purge() === 0 && $st($g['acc']) === 'active');
$h = $mk('h'); $e->requestDeletion($h['acc']); $e->claimPurge($h['acc']); $ck('S5 depois de reivindicada, cancelar falha', !$e->cancelDeletion($h['acc']) && $st($h['acc']) === 'purging');
$age($h['acc']); $ck('S5 e a purga conclui', K::purge() === 1 && $st($h['acc']) === 'erased');
// S6 equipe nunca é apagada por aqui; vínculo sem usuário WordPress só apaga o motor
$sid = wp_insert_user(['user_login' => 'syn-staff', 'user_pass' => wp_generate_password(20), 'user_email' => 'syn-staff@example.invalid', 'role' => 'shop_manager']); $e->register('syn-staff@example.invalid', 'senha-longa-123', []); $sacc = (string)$s->find('accounts', ['email' => 'syn-staff@example.invalid'])['id'];
$s->insert('links', ['account_id' => $sacc, 'provider' => 'wordpress', 'external_id' => (string)$sid]); $e->requestDeletion($sacc); $age($sacc);
$m = $mk('m'); $e->requestDeletion($m['acc']); $age($m['acc']); require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($m['uid']);
$ck('S6 equipe pulada, conta sem usuário WordPress concluída só no motor', K::purge() === 1 && $st($sacc) === 'pending_deletion' && get_userdata($sid)->user_email === 'syn-staff@example.invalid' && $st($m['acc']) === 'erased');
// S7 registros já erased não são tocados de novo
$audit0 = $erasedEvents($a['acc']); K::purge(); $ck('S7 conta já erased não é reprocessada', $erasedEvents($a['acc']) === $audit0 && $audit0 === 1);
// S8 cache de usuário obsoleto
$p = $mk('p'); get_userdata($p['uid']); $e->requestDeletion($p['acc']); $age($p['acc']); K::purge(); $ck('S8 usuário em cache enxerga o estado anonimizado', get_userdata($p['uid'])->user_email === 'erased+' . $p['uid'] . '@invalid');
// S9 concorrência real: dois processos PHP simultâneos sobre as mesmas contas, eraser lento
$w1 = $mk('w1'); $w2 = $mk('w2'); foreach ([$w1, $w2] as $x) { $e->requestDeletion($x['acc']); $age($x['acc']); } $unlock();
$go = microtime(true) + 3; $procs = []; foreach ([0, 1] as $i) { $procs[$i] = proc_open([PHP_BINARY, __FILE__, 'worker', (string)$go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp[$i]); }
$out = []; foreach ($procs as $i => $pr) { $out[$i] = trim(stream_get_contents($pp[$i][1])); proc_close($pr); }
$tot = array_sum(array_map(fn($o) => (int)substr($o, strrpos($o, '=') + 1), $out));
$ck("S9 saída dos processos: " . json_encode($out), true); $ck('S9 dois processos simultâneos: cada conta apagada exatamente uma vez', $tot === 2 && $erasedEvents($w1['acc']) === 1 && $erasedEvents($w2['acc']) === 1 && $st($w1['acc']) === 'erased' && $st($w2['acc']) === 'erased');
$ck('S9 trava liberada ao final', (string)$wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name='" . K::PURGE_LOCK . "'") === '');
// S10 trava vencida (processo morto) é retomada por exatamente um processo
$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s,%s,'no')", K::PURGE_LOCK, (time() - 3600) . ':dead')); $ck('S10 trava vencida é reaproveitada', K::purge() === 0 && (string)$wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name='" . K::PURGE_LOCK . "'") === '');
$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s,%s,'no')", K::PURGE_LOCK, time() . ':vivo')); $z = $mk('z'); $e->requestDeletion($z['acc']); $age($z['acc']);
$ck('S10 trava ativa bloqueia a execução', K::purge() === 0 && $st($z['acc']) === 'pending_deletion'); $unlock(); $ck('S10 liberada, conclui', K::purge() === 1);
// S11 execução passou da validade: outro processo assume a trava no meio dos apagadores; o primeiro para antes de anonimizar ou concluir
$unlock(); $w = $mk('w'); $e->requestDeletion($w['acc']); $age($w['acc']);
add_filter('wp_privacy_personal_data_erasers', function ($x) { $x['mm-thief'] = ['eraser_friendly_name' => 'thief', 'callback' => function ($email, $page) { global $wpdb; $wpdb->update($wpdb->options, ['option_value' => time() . ':outro-processo'], ['option_name' => K::PURGE_LOCK]); wp_cache_delete(K::PURGE_LOCK, 'options'); return ['items_removed' => 0, 'items_retained' => 0, 'messages' => [], 'done' => true]; }]; return $x; }, 100);
$r = K::purge();
$ck('S11 posse perdida: 0 concluídas, conta segue em purging, usuário NÃO anonimizado', $r === 0 && $st($w['acc']) === 'purging' && get_userdata($w['uid'])->user_email === $w['email']);
$ck('S11 trava do outro processo preservada (o primeiro não a apaga)', strpos((string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", K::PURGE_LOCK)), ':outro-processo') !== false);
$ck('S11 nenhum evento erased registrado pelo processo que perdeu a trava', $erasedEvents($w['acc']) === 0);
remove_all_filters('wp_privacy_personal_data_erasers', 100); $unlock(); $ck('S11 quem detém a trava (ou a próxima execução) conclui', K::purge() === 1 && $st($w['acc']) === 'erased' && $erasedEvents($w['acc']) === 1);
// S12 mais contas presas (equipe vinculada) do que o lote: não podem travar a fila de quem está atrás
$unlock(); for ($i = 0; $i <= K::PURGE_BATCH; $i++) { $h = $mk('presa' . $i); (new \WP_User($h['uid']))->set_role('shop_manager'); $e->requestDeletion($h['acc']); $age($h['acc']); }
$v = $mk('atras'); $e->requestDeletion($v['acc']); $age($v['acc']);
$ck('S12 conta atrás de mais de um lote de contas presas é concluída', K::purge() >= 1 && $st($v['acc']) === 'erased' && $st($h['acc']) === 'pending_deletion' && get_userdata($h['uid'])->user_email === $h['email']);
echo "falhas: $fail de $n\n"; exit($fail ? 1 : 0);
