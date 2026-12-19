// LOG-POD-01: comprovante de entrega e PIN opcional. Pedidos sintéticos; sem coleta real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const a = await new Client().login('admin');
const mk = () => Number(wp(`$o=wc_create_order(); $o->set_status("processing"); $o->set_shipping_first_name("Ana"); $o->set_shipping_address_1("Rua A 1"); $o->set_shipping_city("Cidade QA"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("motorista"); $i->set_method_title("x"); $o->add_item($i); $o->save(); echo $o->get_id();`));
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const act = (id, key, values) => a.api(`/r/entregas-loja/${id}/actions/${key}`, 'POST', { values });
const pin = (id) => wp(`echo \\ArchGTi\\Panel2\\Proof::pinForCustomer(wc_get_order(${id}));`);
const meta = (id, k) => wp(`echo wc_get_order(${id})->get_meta("${k}");`);
const driver = Number(wp(`$p=wp_insert_post(["post_type"=>"motorista","post_title"=>"Motorista POD","post_status"=>"publish"]); update_post_meta($p,"_status_motorista","ativo"); echo $p;`));
const assign = (id) => act(id, 'atribuir', { driver: String(driver) });
const ok = { receiver: 'Ana Souza', relation: 'cliente', address_ok: true };
setMod('tracking', true); setMod('own-delivery', true); setMod('delivery-pin', false);
await t('sem PIN: comprovante mínimo obrigatório (recebedor, vínculo, endereço); entregue só pelo comprovante', async () => {
  const o = mk(); await assign(o);
  assert.equal((await act(o, 'ocorrencia', { type: 'delivered' })).status, 422);
  assert.equal((await a.api(`/r/pedidos/${o}/actions/rastreio`, 'POST', { values: { type: 'delivered' } })).status, 409);
  assert.equal((await act(o, 'comprovante', { relation: 'cliente', address_ok: true })).status, 422);
  assert.equal((await act(o, 'comprovante', { receiver: 'Ana', relation: 'cliente', address_ok: false })).status, 422);
  assert.equal((await act(o, 'comprovante', { receiver: 'Ana', relation: 'x', address_ok: true })).status, 422);
  assert.equal(JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o})));`)).some((e) => e.type === 'delivered'), false);
  assert.equal((await act(o, 'comprovante', ok)).status, 200);
  assert.equal(wp(`echo \\ArchGTi\\Panel2\\Tracking::current(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o})))["type"];`), 'delivered');
  assert.equal((await act(o, 'comprovante', ok)).status, 409);
  const d = JSON.stringify((await a.api('/r/entregas-loja/' + o)).data); assert.match(d, /Ana Souza/); assert.doesNotMatch(d, /"key":"(cpf|document)/i);
});
await t('com PIN: política congelada na atribuição, PIN só como hash, nunca no painel; errado conta tentativa; bloqueia no limite', async () => {
  setMod('delivery-pin', true);
  const o = mk(); await assign(o); const p = pin(o); assert.match(p, /^\d{6}$/);
  assert.equal(meta(o, '_ag_pin_policy'), '1'); assert.doesNotMatch(meta(o, '_ag_pin_hash'), new RegExp(p));
  const detail = JSON.stringify((await a.api('/r/entregas-loja/' + o)).data) + JSON.stringify((await a.api('/r/pedidos/' + o)).data); assert.ok(!detail.includes(p), 'PIN vazou ao painel');
  assert.equal((await act(o, 'comprovante', { ...ok, pin: '000000' })).status, 422);
  assert.equal(meta(o, '_ag_pin_tries'), '1');
  for (let i = 0; i < 4; i++) await act(o, 'comprovante', { ...ok, pin: '111111' });
  assert.equal((await act(o, 'comprovante', { ...ok, pin: p })).status, 423); // bloqueado mesmo com PIN certo
  assert.equal((await act(o, 'pin-novo', {})).status, 428); // confirmação exigida
  assert.equal((await a.api(`/r/entregas-loja/${o}/actions/pin-novo`, 'POST', { confirm: true, values: {} })).status, 200);
  const p2 = pin(o); assert.match(p2, /^\d{6}$/); assert.equal(meta(o, '_ag_pin_tries'), '0');
  assert.equal((await act(o, 'comprovante', { ...ok, pin: p })).status === 200 && p !== p2, false); // PIN antigo não vale
  assert.equal((await act(o, 'comprovante', { ...ok, relation: 'terceiro', pin: p2 })).status, 200);
  assert.equal(pin(o), ''); assert.equal(meta(o, '_ag_pin_hash'), ''); // uso único: nada reaproveitável
  assert.equal(JSON.parse(meta(o, '_ag_pod') ? wp(`echo wp_json_encode(wc_get_order(${o})->get_meta("_ag_pod"));`) : '{}').method, 'pin');
});
await t('PIN de outro pedido não vale (amarrado ao pedido); sem PIN só gestor com justificativa; replay após uso é recusado', async () => {
  const o1 = mk(), o2 = mk(); await assign(o1); await assign(o2); const p1 = pin(o1);
  assert.equal((await act(o2, 'comprovante', { ...ok, pin: p1 })).status, 422);
  assert.equal((await act(o2, 'comprovante', ok)).status, 422); // exige PIN ou exceção
  assert.equal((await act(o2, 'comprovante', { ...ok, exception: 'curto' })).status, 422);
  assert.equal((await act(o2, 'comprovante', { ...ok, exception: 'Cliente sem celular, identidade conferida no local' })).status, 200);
  assert.equal(JSON.parse(wp(`echo wp_json_encode(wc_get_order(${o2})->get_meta("_ag_pod"));`)).method, 'excecao');
  assert.equal((await act(o1, 'comprovante', { ...ok, pin: p1 })).status, 200);
  assert.equal((await act(o1, 'comprovante', { ...ok, pin: p1 })).status, 409);
});
await t('política congelada: desligar o módulo não afeta pedido em curso; novas atribuições saem sem PIN', async () => {
  const o = mk(); await assign(o); assert.equal(meta(o, '_ag_pin_policy'), '1');
  setMod('delivery-pin', false);
  assert.equal((await act(o, 'comprovante', ok)).status, 422); // ainda exige PIN/exceção
  const n = mk(); await assign(n); assert.equal(meta(n, '_ag_pin_policy'), '0'); assert.equal(pin(n), '');
  assert.equal((await act(n, 'comprovante', ok)).status, 200);
});
await t('PIN expirado é recusado; concorrência: duas confirmações simultâneas geram um só comprovante', async () => {
  setMod('delivery-pin', true);
  const o = mk(); await assign(o); const p = pin(o);
  wp(`$x=wc_get_order(${o}); $x->update_meta_data("_ag_pin_exp", time()-10); $x->save_meta_data();`);
  assert.equal((await act(o, 'comprovante', { ...ok, pin: p })).status, 410);
  await a.api(`/r/entregas-loja/${o}/actions/pin-novo`, 'POST', { confirm: true, values: {} }); const p2 = pin(o);
  const rs = await Promise.all([act(o, 'comprovante', { ...ok, pin: p2 }), act(o, 'comprovante', { ...ok, pin: p2 })]);
  assert.deepEqual(rs.map((r) => r.status).sort(), [200, 409]);
  assert.equal(JSON.parse(wp(`echo wp_json_encode(array_values(array_filter(\\ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o})), fn($e)=>$e["type"]==="delivered")));`)).length, 1);
});
await t('tentativa frustrada exige motivo e mantém o pedido em aberto', async () => {
  const o = mk(); await assign(o);
  assert.equal((await act(o, 'ocorrencia', { type: 'attempt_failed' })).status, 422);
  assert.equal((await act(o, 'ocorrencia', { type: 'attempt_failed', reason: 'recusa' })).status, 200);
  assert.match(wp(`echo wc_get_order(${o})->get_meta("_ag_track_events")[count(wc_get_order(${o})->get_meta("_ag_track_events"))-1]["note"];`), /Recusa/);
});
setMod('delivery-pin', false);
console.log(fails ? `pod: ${fails} falha(s)` : 'pod: todos ok'); process.exit(fails ? 1 : 0);
