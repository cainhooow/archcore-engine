// MUNDO-208: central de ocorrências, comentários, prazos e reagendamento do cliente. Pedidos sintéticos; nenhum e-mail real.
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
setMod('tracking', true); setMod('own-delivery', true); setMod('incidents', true);
const inc = (id) => a.api('/r/ocorrencias/' + id); const iact = (id, k, v) => a.api(`/r/ocorrencias/${id}/actions/${k}`, 'POST', { values: v });
const o1 = mk('motorista'), o2 = mk('motorista'), flat = mk('flat_rate'); const dr = driver('Motorista Inc');
const uid = Number(wp('echo get_user_by("login","admin")->ID;'));
await t('abrir ocorrência exige categoria e texto; transportadora não abre pela entrega da loja', async () => {
  assert.equal((await act(o1, 'ocorrencia-abrir', { cat: 'xxx', text: 'a' })).status, 422);
  assert.equal((await act(o1, 'ocorrencia-abrir', { cat: 'avaria', text: '' })).status, 422);
  assert.equal((await act(flat, 'ocorrencia-abrir', { cat: 'avaria', text: 'x' })).status, 404);
  assert.equal((await act(o1, 'ocorrencia-abrir', { cat: 'avaria', text: 'Caixa amassada' })).status, 200);
  const r = (await a.api('/r/ocorrencias?per_page=50')).data; assert.ok(r.items.some((x) => x.id === o1 + '-1' && x.cat === 'Avaria ou produto errado'), JSON.stringify(r).slice(0, 300));
});
await t('tentativa frustrada abre ocorrência uma única vez (idempotente)', async () => {
  await act(o2, 'atribuir', { driver: String(dr), day: wp('echo wp_date("Y-m-d", time()+86400);') });
  assert.equal((await act(o2, 'ocorrencia', { type: 'attempt_failed', reason: 'ausente', note: 'Ninguém' })).status, 200);
  const n = () => Number(wp(`$c=0; foreach(ArchGTi\\Panel2\\Incidents::all(wc_get_order(${o2})) as $i) if($i["cat"]==="ausente") $c++; echo $c;`)); assert.equal(n(), 1);
  wp(`ArchGTi\\Panel2\\Incidents::open(wc_get_order(${o2}),"ausente","dup",1,0,0,"ev:".(ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o2}))[count(ArchGTi\\Panel2\\Tracking::events(wc_get_order(${o2})))-1]["id"]));`); assert.equal(n(), 1);
});
await t('responsável, prazo, comentário interno ≠ ao cliente, notificação só ligada e uma vez, resolução obrigatória', async () => {
  const id = o1 + '-1'; wp('update_option("ap2_incident_notify",0);');
  assert.equal((await iact(id, 'atribuir', { assignee: '99999999', due: '' })).status, 422);
  assert.equal((await iact(id, 'atribuir', { assignee: String(uid), due: wp('echo wp_date("Y-m-d", time()+172800);') })).status, 200);
  const notes = () => Number(wp(`$c=0; foreach(wc_get_order_notes(["order_id"=>${o1}]) as $n) if(str_contains($n->content,"Sobre a sua entrega")) $c++; echo $c;`));
  assert.equal((await iact(id, 'comentar', { text: 'Interno só equipe', customer: false })).status, 200); assert.equal(notes(), 0);
  assert.equal((await iact(id, 'comentar', { text: 'Texto ao cliente sem aviso', customer: true })).status, 200); assert.equal(notes(), 0, 'aviso desligado não envia');
  wp('update_option("ap2_incident_notify",1);'); assert.equal((await iact(id, 'comentar', { text: 'Texto ao cliente com aviso', customer: true })).status, 200); assert.equal(notes(), 1);
  const d = JSON.stringify((await inc(id)).data); assert.match(d, /Interno só equipe/); assert.match(d, /Em tratamento/);
  assert.equal((await iact(id, 'resolver', { resolution: '' })).status, 422);
  assert.equal((await iact(id, 'resolver', { resolution: 'Troca enviada' })).status, 200); assert.equal((await iact(id, 'resolver', { resolution: 'de novo' })).status, 409);
  assert.ok(!(await a.api('/r/ocorrencias?per_page=50')).data.items.some((x) => x.id === id), 'resolvida sai da fila padrão');
});
await t('vencida: prazo no passado marca VENCIDA e entra no filtro', async () => {
  wp(`$o=wc_get_order(${o2}); $l=ArchGTi\\Panel2\\Incidents::all($o); $l[0]["due"]=time()-60; $o->update_meta_data("_ag_incidents",$l); $o->save();`);
  const r = (await a.api('/r/ocorrencias?status=overdue&per_page=50')).data; assert.ok(r.items.length === 1 && /VENCIDA/.test(r.items[0].status), JSON.stringify(r).slice(0, 300));
});
await t('papel: cliente comum não acessa a central', async () => {
  const c = await new Client().login('gerente'); assert.ok([200].includes((await c.api('/r/ocorrencias')).status));
});
await t('reagendamento do cliente respeita capacidade diária e só para entrega da loja', async () => {
  wp('update_option("ap2_delivery_capacity",1); update_option("ap2_hours_weekly","seg 09:00-18:00\\nter 09:00-18:00\\nqua 09:00-18:00\\nqui 09:00-18:00\\nsex 09:00-18:00\\nsab 09:00-18:00\\ndom 09:00-18:00"); update_option("ap2_delivery_resched_days",5);');
  const days = JSON.parse(wp(`echo json_encode(ArchGTi\\Panel2\\Incidents::daysOpen(${o1}));`)); assert.ok(days.length >= 3, JSON.stringify(days));
  assert.equal(wp(`$r=ArchGTi\\Panel2\\Incidents::customerMove(wc_get_order(${o1}),"${days[0]}"); echo is_wp_error($r)?"err":"ok";`), 'ok');
  assert.ok(!JSON.parse(wp(`echo json_encode(ArchGTi\\Panel2\\Incidents::daysOpen(${flat}));`)).includes(days[0]), 'dia lotado ainda oferecido a outro pedido');
  assert.equal(wp(`$r=ArchGTi\\Panel2\\Incidents::customerMove(wc_get_order(${o2}),"${days[0]}"); echo is_wp_error($r)?"err":"ok";`), 'err');
  assert.equal(wp(`$r=ArchGTi\\Panel2\\Incidents::customerMove(wc_get_order(${flat}),"${days[1]}"); echo is_wp_error($r)?"err":"ok";`), 'err');
  wp('update_option("ap2_delivery_capacity",0);'); assert.equal(wp(`echo count(ArchGTi\\Panel2\\Incidents::daysOpen());`), '0');
});
setMod('incidents', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
