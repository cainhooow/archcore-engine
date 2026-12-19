// MUNDO-213: avisos opcionais de entrega e retirada (teste/real, idempotência, sem replay). Pedidos sintéticos; nenhum e-mail real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, URL_ } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
// Laboratório descartável: parte de uma base limpa de pedidos para que a paginação não esconda os pedidos do teste.
wp('foreach (wc_get_orders(["limit"=>-1,"return"=>"ids","status"=>array_keys(wc_get_order_statuses())]) as $id) { $x=wc_get_order($id); if($x) $x->delete(true); } echo 1;');
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const a = await new Client().login('admin');
const mk = (method, status = 'processing') => Number(wp(`$o=wc_create_order(); $o->set_status("${status}"); $o->set_billing_phone("11999990000"); $o->set_shipping_first_name("Ana"); $o->set_shipping_address_1("Rua A 1"); $o->set_shipping_address_2("Bairro QA"); $o->set_shipping_city("Cidade QA"); $o->set_shipping_state("SP"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $i->set_method_title("x"); $o->add_item($i); $o->save(); echo $o->get_id();`));
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const driver = (name, status = 'ativo') => Number(wp(`$p=wp_insert_post(["post_type"=>"motorista","post_title"=>"${name}","post_status"=>"publish"]); update_post_meta($p,"_status_motorista","${status}"); echo $p;`));
const list = async (q = '') => (await a.api('/r/entregas-loja' + (q ? q + '&' : '?') + 'per_page=100')).data;
const ids = (r) => (r.items || []).map((x) => Number(x.id));
const act = (id, key, values) => a.api(`/r/entregas-loja/${id}/actions/${key}`, 'POST', { values });
setMod('tracking', true); setMod('own-delivery', true);
const cfg = (live, on) => wp(`update_option("ap2_notices_live",${live ? 1 : 0}); update_option("ap2_notices",json_decode('${JSON.stringify(on)}',true)); echo 1;`);
const ordr = (m = 'motorista') => Number(wp(`$o=wc_create_order(); $o->set_status("processing"); $o->set_billing_first_name("Ana"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${m}"); $i->set_total(0); $o->add_item($i); $o->save(); echo $o->get_id();`));
const notes = (id) => Number(wp(`$c=0; foreach(wc_get_order_notes(["order_id"=>${id}]) as $n) if($n->customer_note) $c++; echo $c;`));
const logN = () => Number(wp('echo count((array)get_option("ap2_notices_log",[]));'));
const ev = (id, type, note = '') => wp(`$r=ArchGTi\\Panel2\\Tracking::add(wc_get_order(${id}),"${type}","store",1,"${note}"); echo is_wp_error($r)?"err":"ok";`);
await t('módulo desligado: nada é registrado nem enviado', async () => {
  setMod('post-sale-notices', false); cfg(true, { out_for_delivery: { on: true } }); const o = ordr(); const n = logN(); ev(o, 'out_for_delivery'); assert.equal(logN(), n); assert.equal(notes(o), 0);
});
await t('ligar o módulo não reenvia histórico: eventos anteriores ao marco ficam de fora', async () => {
  wp('delete_option("ap2_notices_since");'); const old = ordr(); ev(old, 'out_for_delivery'); // antes de ligar
  setMod('post-sale-notices', true); wp('ArchGTi\\Panel2\\Notices::since(); echo 1;'); const n = logN();
  const st = wp(`echo ArchGTi\\Panel2\\Notices::fire(wc_get_order(${old}),"out_for_delivery","antigo",time()-86400);`); assert.equal(st, 'stale'); assert.equal(logN(), n);
});
await t('modo Teste só registra; modo Real cria um único aviso; mesmo evento não duplica; evento desligado não envia', async () => {
  cfg(false, { out_for_delivery: { on: true }, delivered: { on: false } }); const o = ordr(); ev(o, 'out_for_delivery'); assert.equal(notes(o), 0, 'teste enviou'); assert.match(wp('echo json_encode(get_option("ap2_notices_log")[0]);'), /"status":"test"/);
  cfg(true, { out_for_delivery: { on: true }, delivered: { on: false } }); const o2 = ordr(); ev(o2, 'out_for_delivery'); assert.equal(notes(o2), 1);
  const ref = wp(`echo ArchGTi\\Panel2\\Tracking::current(ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o2})))["id"];`);
  assert.equal(wp(`echo ArchGTi\\Panel2\\Notices::fire(wc_get_order(${o2}),"out_for_delivery","${ref}",time());`), 'duplicate'); assert.equal(notes(o2), 1);
  ev(o2, 'attempt_failed', 'Destinatário ausente'); assert.equal(notes(o2), 1, 'evento sem configuração enviou');
});
await t('texto configurável com variáveis; log sem dados pessoais', async () => {
  cfg(true, { attempt_failed: { on: true, text: 'Oi {nome}, pedido {pedido} sem sucesso hoje.' } }); const o = ordr(); ev(o, 'attempt_failed', 'Destinatário ausente');
  assert.equal(wp(`foreach(wc_get_order_notes(["order_id"=>${o}]) as $n) if($n->customer_note) echo $n->content;`), `Oi Ana, pedido #${wp(`echo wc_get_order(${o})->get_order_number();`)} sem sucesso hoje.`);
  assert.ok(!/Ana|@/.test(wp('echo json_encode(get_option("ap2_notices_log"));')), 'log com dado pessoal');
});
await t('atraso: um aviso por dia combinado, só entrega da loja ainda aberta, sem repetir na rodada seguinte', async () => {
  const yest = wp('echo wp_date("Y-m-d", time()-86400);'); cfg(true, { delivery_late: { on: true } }); wp('update_option("ap2_notices_since", time()-7*86400);');
  const late = ordr(), fine = ordr(), pick = ordr('local_pickup'); wp(`foreach([${late},${pick}] as $i){$o=wc_get_order($i);$o->update_meta_data("_ag_deliv_date","${yest}");$o->save();} $o=wc_get_order(${fine}); $o->update_meta_data("_ag_deliv_date","${wp('echo wp_date("Y-m-d", time()+86400);')}"); $o->save();`);
  wp('ArchGTi\\Panel2\\Notices::scan(); echo 1;'); assert.equal(notes(late), 1); assert.equal(notes(fine), 0); assert.equal(notes(pick), 0, 'retirada recebeu aviso de entrega');
  wp('ArchGTi\\Panel2\\Notices::scan(); echo 1;'); assert.equal(notes(late), 1, 'repetiu na segunda rodada');
});
await t('tela de configuração e registro: obrigatórios explicados, prévia, salvar valida e registra auditoria', async () => {
  const s = await a.api('/settings/config-avisos'); assert.equal(s.status, 200); const j = JSON.stringify(s.data); assert.match(j, /não podem ser desligados/); assert.match(j, /prévia/);
  const bad = await a.api('/settings/config-avisos', 'PUT', { values: { text_delivered: 'x'.repeat(301) }, revision: s.data.revision }); assert.equal(bad.status, 422);
  const v = await a.api('/view/avisos-registro'); assert.equal(v.status, 200); assert.match(JSON.stringify(v.data), /Teste|Enviado/);
});
setMod('post-sale-notices', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
