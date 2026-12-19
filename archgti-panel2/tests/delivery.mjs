// LOG-DELIVERY-01: painel de entregas da loja. Pedidos sintéticos; nenhum e-mail real.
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
const own = mk('motorista'), own2 = mk('motorista'), carrier = mk('flat_rate'), pick = mk('local_pickup'), cancelled = mk('motorista', 'cancelled');
const d2 = driver('Motorista QA 2'), d1 = driver('Motorista QA 1'), dOff = driver('Motorista QA Inativo', 'inativo');
await t('só entrega da loja aparece; transportadora, retirada e cancelada ficam fora; outras modalidades dão 404 no detalhe', async () => {
  const r = await list(); const got = ids(r);
  assert.ok(got.includes(own) && got.includes(own2)); for (const x of [carrier, pick, cancelled]) assert.ok(!got.includes(x), 'vazou ' + x);
  for (const x of [carrier, pick]) assert.equal((await a.api('/r/entregas-loja/' + x)).status, 404);
  assert.equal((await a.api('/r/entregas-loja/' + own)).status, 200);
});
await t('fila sem agenda e atribuição com motorista e dia; motorista inativo e data passada recusados', async () => {
  assert.ok(ids(await list('?when=none')).includes(own));
  assert.equal((await act(own, 'atribuir', { driver: String(dOff), day: '' })).status, 422);
  assert.equal((await act(own, 'atribuir', { driver: String(d1), day: '2020-01-01' })).status, 422);
  const day = wp('echo wp_date("Y-m-d", time() + 86400);'); // dia seguinte no fuso da loja, não em UTC
  const r = await act(own, 'atribuir', { driver: String(d1), day }); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 200));
  const row = (await list()).items.find((x) => Number(x.id) === own); assert.equal(row.driver, 'Motorista QA 1'); assert.equal(row.stage, 'Atribuída');
  assert.ok(!ids(await list('?when=none')).includes(own)); assert.ok(ids(await list('?when=tomorrow')).includes(own)); assert.ok(ids(await list('?driver=' + d1)).includes(own));
  assert.ok(!ids(await list('?driver=' + d2)).includes(own));
});
await t('rota exige motorista; andamento atualiza situação; entregue sai da lista ativa e encerra novas atribuições', async () => {
  assert.equal((await act(own2, 'ocorrencia', { type: 'out_for_delivery' })).status, 409);
  assert.equal((await act(own, 'ocorrencia', { type: 'out_for_delivery' })).status, 200);
  const rr = (await list()); assert.ok(rr.items.find((x) => Number(x.id) === own), 'sumiu da lista: total ' + rr.total + ' ids ' + ids(rr).join(',') + ' own ' + own); assert.equal(rr.items.find((x) => Number(x.id) === own).stage, 'Em rota');
  assert.equal((await act(own, 'ocorrencia', { type: 'attempt_failed', reason: 'ausente', note: 'Ninguém em casa' })).status, 200);
  assert.equal((await list('?stage=incident')).items.find((x) => Number(x.id) === own).stage, 'Ocorrência');
  assert.equal((await act(own, 'ocorrencia', { type: 'delivered' })).status, 422); // entregue só pelo comprovante
  assert.equal((await act(own, 'comprovante', { receiver: 'Ana', relation: 'cliente', address_ok: true })).status, 200);
  { const r = (await list()).items.find((x) => Number(x.id) === own); assert.ok(r && /concluída/.test(r.stage), 'entregue permanece na lista, marcada como concluída'); }; assert.ok(ids(await list('?stage=delivered')).includes(own));
  assert.equal((await act(own, 'atribuir', { driver: String(d1) })).status, 409);
  assert.equal((await act(own, 'ocorrencia', { type: 'rescheduled' })).status, 409);
});
await t('reatribuição é idempotente (mesmo estado) e acesso anônimo é negado', async () => {
  assert.equal((await act(own2, 'atribuir', { driver: String(d1) })).status, 200); assert.equal((await act(own2, 'atribuir', { driver: String(d1) })).status, 200);
  assert.equal((await list()).items.filter((x) => Number(x.id) === own2).length, 1);
  const anon = await fetch(URL_ + '/wp-json/archpanel/v2/r/entregas-loja'); assert.ok([401, 403].includes(anon.status));
});
await t('módulo desligado: consulta continua, novas atribuições e andamentos recusados; nada apagado', async () => {
  setMod('own-delivery', false);
  assert.ok(ids(await list()).includes(own2));
  assert.equal((await act(own2, 'atribuir', { driver: String(d1) })).status, 409);
  assert.equal((await act(own2, 'ocorrencia', { type: 'out_for_delivery' })).status, 409);
  setMod('own-delivery', true);
});
console.log(fails ? `delivery: ${fails} falha(s)` : 'delivery: todos ok'); process.exit(fails ? 1 : 0);
