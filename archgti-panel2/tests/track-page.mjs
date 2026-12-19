// MUNDO-220: página /track/ com linha do tempo e e-mail com o código. Pedido sintético; nenhum e-mail enviado.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0; const t = (n, f) => { try { f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
wp("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ap2_trk_%'\"); echo 1;"); // zera o limite de consultas entre execuções
setMod('tracking', true); setMod('tracking-public', true);
const o = JSON.parse(wp(`$o=wc_create_order(); $o->set_billing_email("qa-track@example.invalid"); $o->set_billing_first_name("Cliente"); $o->set_shipping_city("Pariquera-Açu"); $o->set_status("processing"); $o->save(); echo json_encode(["id"=>$o->get_id(),"code"=>ArchGTi\\Panel2\\Tracking::code($o)]);`));
const cls = 'ArchGTi\\MundoM\\Core\\Layout\\Commerce';
const o2 = JSON.parse(wp(`$o=wc_create_order(); $o->set_status("processing"); $o->save(); echo json_encode(["id"=>$o->get_id(),"code"=>ArchGTi\\Panel2\\Tracking::code($o)]);`));
t('regressão: cada código acha o próprio pedido (não "qualquer pedido com código")', () => { assert.equal(wp(`echo ArchGTi\\Panel2\\Tracking::find("${o.code}")->get_id();`), String(o.id)); assert.equal(wp(`echo ArchGTi\\Panel2\\Tracking::find("${o2.code}")->get_id();`), String(o2.id)); });
t('regressão: evento gravado na mesma requisição que gerou o código persiste (sem meta duplicada)', () => {
  assert.equal(wp(`$o=wc_create_order(); $o->set_status("processing"); $o->save(); ArchGTi\\Panel2\\Tracking::code($o); ArchGTi\\Panel2\\Tracking::add($o,"preparing","store",1,"x"); ArchGTi\\Panel2\\Tracking::add($o,"shipped","store",1,"y"); $id=$o->get_id(); wp_cache_flush(); echo count(ArchGTi\\Panel2\\Tracking::events(wc_get_order($id))); $o2=wc_get_order($id); $o2->delete(true);`), '3');
});
t('classe da página existe', () => assert.equal(wp(`echo class_exists("${cls.replace(/\\/g, '\\\\')}")?"y":"n";`), 'y'));
const R = (get, post) => wp(`$_GET=${get}; $_POST=${post}; echo ${cls}::tracking();`);
t('sem código: formulário novo, sem linha do tempo', () => { const h = R('[]', '[]'); assert.match(h, /ac_code/); assert.doesNotMatch(h, /ac-tl__list/); assert.doesNotMatch(h, /order_tracking|track_order/); });
t('código por link: linha do tempo, sem destino', () => { const h = R(`["rastreio"=>"${o.code}"]`, '[]'); assert.match(h, /ac-tl__list/); assert.match(h, /Pedido recebido/); assert.doesNotMatch(h, /Pariquera/); assert.doesNotMatch(h, /qa-track@/); });
t('código + e-mail correto: mostra destino; e-mail errado não mostra', () => {
  assert.match(R('[]', `["ac_code"=>"${o.code}","ac_mail"=>"qa-track@example.invalid"]`), /Pariquera/);
  assert.doesNotMatch(R('[]', `["ac_code"=>"${o.code}","ac_mail"=>"outro@example.invalid"]`), /Pariquera/);
});
t('código inexistente: mensagem de erro, sem vazamento', () => { const h = R('[]', '["ac_code"=>"MM-AAAAA-BBBBB"]'); assert.match(h, /não encontrado/); assert.doesNotMatch(h, /ac-tl__list/); });
t('link do rastreio aponta para a página /track/ quando existe', () => assert.match(wp(`echo ArchGTi\\Panel2\\Tracking::link("${o.code}");`), /rastreio=MM-/));
t('e-mail do cliente leva o código e o link; e-mail da loja não', () => {
  const cust = wp(`$o=wc_get_order(${o.id}); ob_start(); ArchGTi\\Panel2\\Tracking::email($o,false,false); echo ob_get_clean();`);
  assert.ok(cust.includes(o.code)); assert.match(cust, /Acompanhar meu pedido/);
  assert.equal(wp(`$o=wc_get_order(${o.id}); ob_start(); ArchGTi\\Panel2\\Tracking::email($o,true,false); echo ob_get_clean();`), '');
  assert.ok(wp(`$o=wc_get_order(${o.id}); ob_start(); ArchGTi\\Panel2\\Tracking::email($o,false,true); echo ob_get_clean();`).includes(o.code));
});
t('módulo público desligado: volta ao formulário nativo e e-mail não leva código', () => {
  setMod('tracking-public', false);
  assert.doesNotMatch(R(`["rastreio"=>"${o.code}"]`, '[]'), /ac-tl__list/);
  assert.equal(wp(`$o=wc_get_order(${o.id}); ob_start(); ArchGTi\\Panel2\\Tracking::email($o,false,false); echo ob_get_clean();`), '');
});
wp(`wc_get_order(${o.id})->delete(true);`);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
