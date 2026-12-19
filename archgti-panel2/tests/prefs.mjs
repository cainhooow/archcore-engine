// LOG-PREF-01: preferências de entrega. Pedidos sintéticos; nenhum e-mail real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const a = await new Client().login('admin');
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const snap = (method, extra = '') => wp(`$o=wc_create_order(); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $i->set_total(5); $o->add_item($i); $o->save();
 do_action("woocommerce_checkout_create_order",$o,["ag_pref_day"=>"sab","ag_pref_slot"=>"manha","ag_pref_when"=>"avisar","ag_pref_note"=>"<b>Portão azul</b>\\n".str_repeat("x",300)${extra}]); $o->save();
 $p=$o->get_meta("_ag_deliv_pref",true); echo json_encode(["id"=>$o->get_id(),"p"=>$p?:null]);`);
setMod('tracking', true); setMod('own-delivery', true);
await t('módulo desligado por padrão: nada é gravado', async () => {
  setMod('delivery-prefs', false); assert.equal(JSON.parse(snap('motorista')).p, null);
});
setMod('delivery-prefs', true);
await t('entrega da loja: grava snapshot higienizado, sem garantia', async () => {
  const r = JSON.parse(snap('motorista')); assert.equal(r.p.day, 'sab'); assert.equal(r.p.slot, 'manha'); assert.equal(r.p.guarantee, false);
  assert.ok(r.p.note.length <= 200 && !r.p.note.includes('<') && !r.p.note.includes('\n'), r.p.note.slice(0, 40));
});
await t('transportadora e retirada nunca recebem a preferência', async () => {
  for (const m of ['flat_rate', 'local_pickup']) assert.equal(JSON.parse(snap(m)).p, null, m);
});
await t('valores fora da lista são descartados', async () => {
  const r = JSON.parse(wp(`echo json_encode(ArchGTi\\Panel2\\DeliveryPrefs::clean(["day"=>"xyz","slot"=>["a"],"when"=>"portaria","note"=>""]));`)); assert.equal(r.day, ''); assert.equal(r.slot, ''); assert.equal(r.when, 'portaria');
});
await t('endereço guardado só por hash; painel mostra preferência', async () => {
  const k = wp(`echo ArchGTi\\Panel2\\DeliveryPrefs::addrKey("01310-100","Av. Paulista 1000");`); assert.match(k, /^[0-9a-f]{16}$/);
  const id = JSON.parse(snap('motorista')).id; const r = await a.api('/r/entregas-loja/' + id); assert.equal(r.status, 200);
  assert.ok(JSON.stringify(r.data).includes('Preferência do cliente'), 'painel ausente');
});
await t('desligar o módulo remove campos do checkout', async () => {
  setMod('delivery-prefs', false); assert.equal(wp(`echo count(array_filter(array_keys(apply_filters("woocommerce_checkout_fields",["order"=>[]])["order"]),fn($k)=>str_starts_with($k,"ag_pref_")));`), '0');
  setMod('delivery-prefs', true); assert.equal(wp(`echo count(array_filter(array_keys(apply_filters("woocommerce_checkout_fields",["order"=>[]])["order"]),fn($k)=>str_starts_with($k,"ag_pref_")));`), '4');
});
// --- Minha Conta: reagendamento explícito pelo cliente ---
const { Client: C2, env } = await import('./client.mjs');
const cust = (login) => Number(wp(`require_once ABSPATH."wp-admin/includes/user.php"; $u=get_user_by("login","${login}"); if($u) wp_delete_user($u->ID); echo wp_insert_user(["user_login"=>"${login}","user_pass"=>"${env.LAB_PASS}","user_email"=>"${login}@example.test","role"=>"customer"]);`));
const cu = cust('qa_cli1'), cu2 = cust('qa_cli2');
const mkFor = (method, uid) => Number(wp(`$o=wc_create_order(["customer_id"=>${uid}]); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $o->add_item($i); $o->save(); echo $o->get_id();`));
const view = async (c, id) => { const r = await c.raw(wp(`echo wc_get_order(${id})->get_view_order_url();`).replace(/^https?:\/\/[^/]+/, '')); return r.text(); };
const form = async (c, id, html) => { const m = html.match(/name="([a-z_]+nonce)" value="([^"]+)"/g) || []; return m; };
await t('cliente dono reagenda a própria preferência; histórico; outro cliente não consegue', async () => {
  setMod('delivery-prefs', true);
  const o = mkFor('motorista', cu); const c1 = new C2(); await c1.login('qa_cli1');
  const html = await view(c1, o); assert.ok(html.includes('ag_pref_o_nonce'), 'formulário ausente');
  const nonce = html.match(/name="ag_pref_o_nonce" value="([^"]+)"/)[1];
  const post = (c, id, n, vals) => c.raw(wp(`echo wc_get_order(${id})->get_view_order_url();`).replace(/^https?:\/\/[^/]+/, ''), { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ag_pref_o_id: String(id), ag_pref_o_nonce: n, ...vals }) });
  await post(c1, o, nonce, { day: 'qui', slot: 'tarde', when: 'avisar', note: 'Tocar o interfone' });
  assert.equal(wp(`echo wc_get_order(${o})->get_meta("_ag_deliv_pref")["slot"];`), 'tarde');
  await post(c1, o, nonce, { day: 'sex', slot: 'manha', when: '', note: '' });
  assert.equal(wp(`$h=wc_get_order(${o})->get_meta("_ag_deliv_pref_hist"); echo count($h)."/".$h[0]["slot"];`), '1/tarde');
  const c2 = new C2(); await c2.login('qa_cli2'); await post(c2, o, nonce, { day: 'sab', slot: 'noite', when: '', note: 'invasor' });
  assert.equal(wp(`echo wc_get_order(${o})->get_meta("_ag_deliv_pref")["day"];`), 'sex'); // outro cliente: nada muda
  wp(`$x=wc_get_order(${o}); $x->set_status("completed"); $x->save(); echo 1;`); await post(c1, o, nonce, { day: 'seg', slot: '', when: '', note: '' });
  assert.equal(wp(`echo wc_get_order(${o})->get_meta("_ag_deliv_pref")["day"];`), 'sex'); // pedido encerrado não muda
});
await t('cliente reagenda retirada: vaga valida, move, histórico; horário cheio recusado', async () => {
  setMod('tracking', true); setMod('agenda', true); setMod('pickup-scheduling', true);
  const d = new Date(Date.now() + 5 * 864e5); while (d.getUTCDay() !== 1) d.setTime(d.getTime() + 864e5); const M = d.toISOString().slice(0, 10);
  wp(`update_option("ap2_hours_weekly","seg 09:00-12:00"); update_option("ap2_hours_exceptions",""); update_option("ap2_pickup_capacity",1); update_option("ap2_pickup_capacity_dates",""); update_option("ap2_pickup_slot_minutes",60); update_option("ap2_pickup_lead_hours",1); update_option("ap2_pickup_days_ahead",14); global $wpdb; $wpdb->query("DELETE FROM ".ArchGTi\\Panel2\\Pickup::table()); echo 1;`);
  const o = mkFor('local_pickup', cu); const other = mkFor('local_pickup', cu2);
  wp(`ArchGTi\\Panel2\\Pickup::reserve(${other},"${M}","10:00"); echo 1;`);
  const c1 = new C2(); await c1.login('qa_cli1'); const html = await view(c1, o); assert.ok(html.includes('ag_pick_nonce') && html.includes(M + '|09:00') === true, 'form/slot');
  assert.ok(!html.includes(M + '|10:00'), 'vaga cheia oferecida');
  const nonce = html.match(/name="ag_pick_nonce" value="([^"]+)"/)[1];
  const url = wp(`echo wc_get_order(${o})->get_view_order_url();`).replace(/^https?:\/\/[^/]+/, '');
  const post = (slot) => c1.raw(url, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ag_pick_order: String(o), ag_pick_nonce: nonce, ag_pick_new: slot }) });
  await post(M + '|10:00'); assert.equal(wp(`echo wc_get_order(${o})->get_meta("_ag_pick")?"y":"n";`), 'n'); // cheio: recusado
  await post(M + '|09:00'); assert.equal(wp(`echo wc_get_order(${o})->get_meta("_ag_pick")["slot"];`), '09:00');
  assert.equal(wp(`echo ArchGTi\\Panel2\\Pickup::used("${M}","09:00");`), '1');
  setMod('pickup-scheduling', false);
});
setMod('delivery-prefs', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
