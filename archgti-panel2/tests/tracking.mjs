// LOG-TRACK-01: código interno, linha do tempo, consulta pública. Pedidos sintéticos do laboratório; nenhum e-mail real sai (SMTP do lab é inerte).
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, URL_ } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const a = await new Client().login('admin');
const mk = (method, email = 'cliente.qa@example.invalid') => Number(wp(`$o=wc_create_order(); $o->set_date_created(time()-3600); $o->set_billing_email("${email}"); $o->set_billing_first_name("Joana"); $o->set_billing_phone("11999990000"); $o->set_billing_address_1("Rua Secreta 123"); $o->set_billing_city("Sao Paulo"); $o->set_billing_state("SP"); $o->set_shipping_first_name("Joana"); $o->set_shipping_address_1("Rua Secreta 123"); $o->set_shipping_address_2("Centro"); $o->set_shipping_city("Sao Paulo"); $o->set_shipping_state("SP"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $i->set_method_title("x"); $o->add_item($i); $o->save(); $o=wc_get_order($o->get_id()); $o->update_meta_data("_ag_track_events",[["id"=>"seed","type"=>"received","ts"=>time()-3600,"source"=>"system","actor"=>0,"note"=>""]]); $o->save(); echo $o->get_id();`));
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const code = (id) => wp(`echo \\ArchGTi\\Panel2\\Tracking::code(wc_get_order(${id}));`);
const evs = (id) => JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${id})));`));
const add = (id, type, ref = '', ts = 'null', note = '') => JSON.parse(wp(`$r=\\ArchGTi\\Panel2\\Tracking::add(wc_get_order(${id}),"${type}","store",1,"${note}","${ref}",${ts}); echo wp_json_encode(is_wp_error($r)?["err"=>$r->get_error_message()]:$r);`));
const pub = async (body) => { const r = await fetch(URL_ + '/?rest_route=/archpanel2/v1/track', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body) }); return { status: r.status, text: await r.text() }; };
const act = (id, key, values) => a.api(`/r/pedidos/${id}/actions/${key}`, 'POST', { values });
setMod('tracking', true); setMod('tracking-public', false);
const own = mk('motorista'), carrier = mk('flat_rate'), pick = mk('local_pickup');
await t('código opaco, formato fixo, estável e único por pedido; cria evento recebido sem notificar', async () => {
  const c = [own, carrier, pick].map(code);
  c.forEach((x) => assert.match(x, /^MM-[2-9A-HJKMNP-Z]{5}-[2-9A-HJKMNP-Z]{5}$/));
  assert.equal(new Set(c).size, 3); assert.equal(code(own), c[0]);
  assert.deepEqual(evs(own).map((e) => e.type), ['received']);
  assert.equal(wp(`echo count(wc_get_order_notes(["order_id"=>${own},"type"=>"customer"]));`), '0');
});
await t('modalidade vem do método persistido e limita os eventos', async () => {
  assert.equal(wp(`echo \\ArchGTi\\Panel2\\Tracking::mode(wc_get_order(${own}));`), 'own');
  assert.equal(wp(`echo \\ArchGTi\\Panel2\\Tracking::mode(wc_get_order(${pick}));`), 'pickup');
  assert.ok(add(pick, 'shipped').err); assert.ok(add(carrier, 'pickup_ready').err); assert.ok(add(own, 'in_transit').err);
  assert.equal(add(own, 'out_for_delivery').type, 'out_for_delivery');
});
await t('idempotente: mesmo evento (ref) não duplica; fora de ordem entra pelo horário e não vira status atual', async () => {
  const now = Math.floor(Date.now() / 1000);
  add(carrier, 'shipped', 'r1', now - 100); const d = add(carrier, 'shipped', 'r1', now - 100); assert.equal(d.duplicate, true);
  add(carrier, 'in_transit', 'r2', now - 50);
  add(carrier, 'preparing', 'r3', now - 500); // chega atrasado, horário antigo
  const e = evs(carrier); assert.deepEqual(e.map((x) => x.type), ['received', 'preparing', 'shipped', 'in_transit']);
  assert.equal(wp(`echo \\ArchGTi\\Panel2\\Tracking::current(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${carrier})))["type"];`), 'in_transit');
});
await t('evento final protege contra eventos posteriores; cancelamento ainda permitido; futuro recusado', async () => {
  const now = Math.floor(Date.now() / 1000);
  assert.equal(add(carrier, 'delivered', 'r4', now - 10).type, 'delivered');
  assert.ok(add(carrier, 'in_transit', 'r5', now - 5).err);
  assert.ok(add(carrier, 'shipped', 'r6', now + 99999).err);
  assert.equal(wp(`echo \\ArchGTi\\Panel2\\Tracking::current(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${carrier})))["type"];`), 'delivered');
});
await t('ação do painel: registra evento, mostra a linha do tempo no detalhe, exige permissão', async () => {
  const r = await act(pick, 'rastreio', { type: 'pickup_ready', note: 'Pode retirar no balcão.' }); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 200));
  assert.ok(evs(pick).some((e) => e.type === 'pickup_ready' && e.note.includes('balcão')));
  const d = await a.api(`/r/pedidos/${pick}`); assert.match(JSON.stringify(d), /Rastreio · MM-/);
  const lido = await act(pick, 'rastreio-lido', {}); assert.equal(lido.status, 200);
  assert.equal((await act(pick, 'rastreio-lido', {})).status, 200); assert.equal(evs(pick).filter((e) => e.type === 'read').length, 1);
  const anon = await fetch(URL_ + `/wp-json/archpanel/v2/r/pedidos/${pick}/actions/rastreio-lido`, { method: 'POST' }); assert.ok([401, 403].includes(anon.status));
});
await t('aviso ao cliente só quando pedido explicitamente; mensagem sem link com consulta pública desligada', async () => {
  const before = Number(wp(`echo count(wc_get_order_notes(["order_id"=>${own},"type"=>"customer"]));`));
  await act(own, 'rastreio', { type: 'rescheduled', note: 'Nova data amanhã.' });
  assert.equal(Number(wp(`echo count(wc_get_order_notes(["order_id"=>${own},"type"=>"customer"]));`)), before);
  await act(own, 'rastreio', { type: 'attempt_failed', note: 'Ninguém em casa.', notify: true });
  const notes = wp(`echo implode("|",array_map(fn($n)=>$n->content,wc_get_order_notes(["order_id"=>${own},"type"=>"customer"])));`);
  assert.match(notes, /Ninguém em casa/); assert.doesNotMatch(notes, /rastreio=/);
});
await t('consulta pública desligada por padrão (404) e não revela nada', async () => {
  const r = await pub({ code: code(own) }); assert.equal(r.status, 404); assert.doesNotMatch(r.text, /MM-|Joana/);
});
setMod('tracking-public', true);
await t('consulta pública: sem dados pessoais; e-mail certo libera nome/bairro/cidade; e-mail errado não', async () => {
  const c = code(own);
  const r = await pub({ code: c }); assert.equal(r.status, 200, c + ' ' + r.text.slice(0, 120)); const j = JSON.parse(r.text);
  assert.equal(j.verified, false); assert.ok(j.events.length >= 2);
  for (const secret of ['cliente.qa', '11999990000', 'Rua Secreta', 'Joana', 'Centro']) assert.ok(!r.text.includes(secret), 'vazou ' + secret);
  const v = JSON.parse((await pub({ code: c, email: 'CLIENTE.QA@example.invalid' })).text);
  assert.equal(v.verified, true); assert.equal(v.destination.recipient, 'Joana'); assert.ok(!JSON.stringify(v).includes('Rua Secreta'));
  assert.equal(JSON.parse((await pub({ code: c, email: 'outro@example.invalid' })).text).verified, false);
});
await t('código inválido ou adivinhado dá 404 genérico; ids sequenciais não funcionam', async () => {
  for (const c of ['MM-AAAAA-AAAAA', String(own), "MM-23456-2345'", '']) assert.equal((await pub({ code: c })).status, 404);
});
await t('limite de consultas: depois do teto responde 429', async () => {
  let last = 0; for (let i = 0; i < 40; i++) last = (await pub({ code: 'MM-AAAAA-AAAAA' })).status; assert.equal(last, 429);
  wp('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%ap2_trk_%\'");');
});
await t('módulo desligado: novos eventos recusados, histórico e códigos preservados, consulta pública sai do ar', async () => {
  setMod('tracking', false);
  const n = evs(own).length; const r = await act(own, 'rastreio', { type: 'delivered' }); assert.equal(r.status, 409, JSON.stringify(r.data).slice(0, 200));
  assert.equal(evs(own).length, n); assert.match(code(own), /^MM-/);
  assert.equal((await pub({ code: code(own) })).status, 404);
  setMod('tracking', true); setMod('tracking-public', false);
});
await t('Melhor Envio: eventos só de datas reais, idempotente, só para transportadora; sem etapas inventadas', async () => {
  const o = mk('flat_rate'); const payload = JSON.stringify({ generated_at: new Date(Date.now() - 1800e3).toISOString(), posted_at: new Date(Date.now() - 900e3).toISOString(), tracking: 'AB123456789BR' });
  const run = () => JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\Panel2\\Tracking::reconcile(wc_get_order(${o}), json_decode('${payload}', true)));`));
  assert.equal(run().added, 2); assert.equal(run().added, 0);
  const e = evs(o); assert.deepEqual(e.map((x) => x.type), ['received', 'awaiting_pickup', 'shipped']);
  assert.match(e.at(-1).note, /AB123456789BR/);
  const d = JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\Panel2\\Tracking::reconcile(wc_get_order(${mk('local_pickup')}), json_decode('${payload}', true)));`)); assert.equal(d.added, 0);
  const none = JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\Panel2\\Tracking::carrierEvents(["tracking"=>"X"]));`)); assert.deepEqual(none, []);
  assert.equal((await act(o, 'rastreio-transportadora', {})).status, 409); // plugin ME inativo no lab: falha clara, nada gravado
});
console.log(fails ? `tracking: ${fails} falha(s)` : 'tracking: todos ok'); process.exit(fails ? 1 : 0);
