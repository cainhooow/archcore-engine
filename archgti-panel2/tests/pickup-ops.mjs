// MUNDO-174/203: fluxo operacional da retirada e PIN independente. Pedidos sintéticos; sem e-mail real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 600)); } };
const a = await new Client().login('admin');
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const mk = (m) => Number(wp(`$o=wc_create_order(); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${m}"); $o->add_item($i); $o->set_billing_first_name("Ana"); $o->save(); echo $o->get_id();`));
const act = (id, k, v = {}) => a.api(`/r/retiradas/${id}/actions/${k}`, 'POST', { values: v, confirm: true });
const pin = (id) => wp(`echo \\ArchGTi\\Panel2\\Proof::pinForCustomer(wc_get_order(${id}));`);
const ok = { receiver: 'Ana Souza', relation: 'cliente', address_ok: true };
const stage = (id) => wp(`echo ArchGTi\\Panel2\\Tracking::current(ArchGTi\\Panel2\\Tracking::events(wc_get_order(${id})))["type"];`);
setMod('tracking', true); setMod('own-delivery', true); setMod('agenda', true);
await t('só retiradas aparecem; entrega da loja e transportadora dão 404', async () => {
  const p = mk('local_pickup'), o = mk('motorista'), c = mk('flat_rate');
  const ids = (await a.api('/r/retiradas?per_page=100')).data.items.map((x) => Number(x.id)); assert.ok(ids.includes(p) && !ids.includes(o) && !ids.includes(c));
  for (const x of [o, c]) assert.equal((await a.api('/r/retiradas/' + x)).status, 404);
});
await t('PIN de retirada é independente do de entrega (política congelada ao marcar pronta)', async () => {
  setMod('delivery-pin', true); setMod('pickup-pin', false);
  const p = mk('local_pickup'); assert.equal((await act(p, 'pronto')).status, 200); assert.equal(pin(p), ''); // entrega exige PIN, retirada não
  assert.equal((await act(p, 'retirado', { receiver: 'Ana', relation: 'cliente', address_ok: false })).status, 422);
  assert.equal((await act(p, 'retirado', ok)).status, 200); assert.equal(stage(p), 'picked_up');
  assert.equal((await act(p, 'retirado', ok)).status, 409);
  setMod('delivery-pin', false); setMod('pickup-pin', true);
  const q = mk('local_pickup'); assert.equal((await act(q, 'pronto')).status, 200); assert.match(pin(q), /^\d{6}$/);
  const d = mk('motorista'); wp(`ArchGTi\\Panel2\\Proof::snapshot(wc_get_order(${d})); echo 1;`); assert.equal(pin(d), ''); // entrega sem PIN com delivery-pin off
});
await t('com PIN: sem PIN só gestor com justificativa; PIN errado não confirma; PIN certo confirma uma vez', async () => {
  setMod('pickup-pin', true); const q = mk('local_pickup'); await act(q, 'pronto'); const p = pin(q);
  assert.equal((await act(q, 'retirado', { ...ok, pin: '000000' })).status, 422); assert.equal(stage(q), 'pickup_ready');
  assert.equal((await act(q, 'retirado', ok)).status, 422); // admin é gestor, mas sem justificativa
  assert.equal((await act(q, 'retirado', { ...ok, pin: p })).status, 200); assert.equal(stage(q), 'picked_up'); assert.equal(pin(q), '');
  assert.equal((await act(q, 'retirado', { ...ok, pin: p })).status, 409); // replay
  const e = mk('local_pickup'); await act(e, 'pronto'); assert.equal((await act(e, 'retirado', { ...ok, exception: 'Cliente sem celular, documento conferido pelo gestor' })).status, 200);
});
await t('retirado nunca por evento manual; não comparecimento libera a vaga e encerra', async () => {
  const q = mk('local_pickup'); assert.equal((await a.api(`/r/pedidos/${q}/actions/rastreio`, 'POST', { values: { type: 'picked_up' } })).status, 409);
  wp(`ArchGTi\\Panel2\\Pickup::install(); $o=wc_get_order(${q}); $o->update_meta_data("_ag_pick",["day"=>"2031-01-06","slot"=>"09:00"]); $o->save_meta_data(); global $wpdb; $wpdb->replace(ArchGTi\\Panel2\\Pickup::table(),["order_id"=>${q},"day"=>"2031-01-06","slot"=>"09:00","created_at"=>current_time("mysql",true)]); echo 1;`);
  assert.equal((await act(q, 'nao-compareceu')).status, 200); assert.equal(stage(q), 'pickup_no_show');
  assert.equal(wp(`echo ArchGTi\\Panel2\\Pickup::used("2031-01-06","09:00");`), '0');
  assert.equal((await act(q, 'retirado', ok)).status, 409);
});
setMod('pickup-pin', false); setMod('delivery-pin', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
