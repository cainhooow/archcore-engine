// MUNDO-211/202: funções operacionais, escopo de objeto do entregador, revogação imediata. Pedidos sintéticos.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, env } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
// Laboratório descartável: parte de uma base limpa de pedidos para que a paginação não esconda os pedidos do teste.
wp('foreach (wc_get_orders(["limit"=>-1,"return"=>"ids","status"=>array_keys(wc_get_order_statuses())]) as $id) { $x=wc_get_order($id); if($x) $x->delete(true); } echo 1;');
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 600)); } };
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const user = (login, role) => Number(wp(`$u=get_user_by("login","${login}"); require_once ABSPATH."wp-admin/includes/user.php"; if($u){wp_delete_user($u->ID);} $id=wp_insert_user(["user_login"=>"${login}","user_pass"=>"${env.LAB_PASS}","user_email"=>"${login}@example.test","role"=>"${role}"]); echo $id;`));
const mkOrder = (m, drv) => Number(wp(`$o=wc_create_order(); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${m}"); $o->add_item($i); $o->set_shipping_first_name("Ana"); $o->set_billing_phone("11999990000"); ${drv ? `$o->update_meta_data("_ag_deliv_driver",${drv});` : ''} $o->save(); echo $o->get_id();`));
const motorista = (name, uid) => Number(wp(`$p=wp_insert_post(["post_type"=>"motorista","post_title"=>"${name}","post_status"=>"publish"]); update_post_meta($p,"_status_motorista","ativo"); ${uid ? `update_post_meta($p,"_ag_user_id",${uid});` : ''} echo $p;`));
setMod('tracking', true); setMod('own-delivery', true); setMod('agenda', true); setMod('role-workspaces', true); setMod('delivery-pin', false);
wp('delete_option("ap2_roles_v"); do_action("init"); echo 1;');
await t('funções criadas com capacidades mínimas', async () => {
  assert.equal(wp('echo implode(",",array_map(fn($r)=>get_role($r)?"y":"n",["ag_entregador","ag_vendedor","ag_atendimento","ag_separador"]));'), 'y,y,y,y');
  assert.equal(wp('$c=get_role("ag_entregador")->capabilities; echo isset($c["edit_shop_orders"])||isset($c["manage_woocommerce"])||isset($c["edit_posts"])?"excesso":"ok";'), 'ok');
});
const u1 = user('qa_ent1', 'ag_entregador'), u2 = user('qa_ent2', 'ag_entregador'), uv = user('qa_vend', 'ag_vendedor'), us = user('qa_sep', 'ag_separador'), ux = user('qa_cliente', 'customer');
const m1 = motorista('QA Ent 1', u1), m2 = motorista('QA Ent 2', u2);
const o1 = mkOrder('motorista', m1), o2 = mkOrder('motorista', m2), oc = mkOrder('flat_rate', m1), op = mkOrder('local_pickup', m1), o3 = mkOrder('motorista', m1);
const d1 = await new Client().login('qa_ent1');
await t('entregador vê só as próprias entregas; outras, transportadora e retirada dão 404', async () => {
  const r = await d1.api('/r/minhas-entregas?per_page=100'); assert.equal(r.status, 200);
  const ids = r.data.items.map((x) => Number(x.id)); assert.ok(ids.includes(o1) && ids.includes(o3)); for (const x of [o2, oc, op]) assert.ok(!ids.includes(x), 'vazou ' + x);
  for (const x of [o2, oc, op]) assert.equal((await d1.api('/r/minhas-entregas/' + x)).status, 404);
  assert.equal((await d1.api(`/r/minhas-entregas/${o2}/actions/ocorrencia`, 'POST', { values: { type: 'out_for_delivery' } })).status, 404);
  assert.equal((await d1.api(`/r/minhas-entregas/${o2}/actions/comprovante`, 'POST', { values: { receiver: 'Ana', relation: 'cliente', address_ok: true } })).status, 404);
});
await t('entregador não acessa pedidos, agenda, entregas da loja, retiradas, configurações nem módulos', async () => {
  for (const p of ['/r/pedidos', '/r/entregas-loja', '/r/agenda', '/r/retiradas', '/settings/config-horarios', `/r/pedidos/${o1}`, `/r/entregas-loja/${o1}`]) assert.ok([403, 404].includes((await d1.api(p)).status), p);
  assert.equal((await d1.api(`/r/entregas-loja/${o1}/actions/atribuir`, 'POST', { values: { driver: String(m1), day: '' } })).status, 403);
});
await t('entregador executa o fluxo próprio: rota, tentativa frustrada exige motivo, entrega com comprovante; exceção de PIN é ignorada', async () => {
  const act = (id, k, v) => d1.api(`/r/minhas-entregas/${id}/actions/${k}`, 'POST', { values: v });
  assert.equal((await act(o1, 'ocorrencia', { type: 'attempt_failed' })).status, 422);
  assert.equal((await act(o1, 'ocorrencia', { type: 'delivered' })).status, 422);
  assert.equal((await act(o1, 'ocorrencia', { type: 'out_for_delivery' })).status, 200);
  assert.equal((await act(o1, 'comprovante', { receiver: 'Ana', relation: 'cliente', address_ok: false })).status, 422);
  assert.equal((await act(o1, 'comprovante', { receiver: 'Ana Souza', relation: 'cliente', address_ok: true })).status, 200);
  assert.ok((await d1.api('/r/minhas-entregas?per_page=100')).data.items.some((x) => Number(x.id) === o1 && /concluída/.test(x.stage))); // concluída sai da lista ativa
  const body = JSON.stringify((await d1.api('/r/minhas-entregas/' + o3)).data); assert.ok(!/total|payment|billing_email|cpf/i.test(body), 'dado desnecessário');
  setMod('delivery-pin', true); const o4 = mkOrder('motorista', m1); wp(`ArchGTi\\Panel2\\Proof::snapshot(wc_get_order(${o4})); echo 1;`);
  assert.equal((await act(o4, 'comprovante', { receiver: 'Ana Souza', relation: 'cliente', address_ok: true, exception: 'Cliente sem celular, conferi documento' })).status, 422); setMod('delivery-pin', false);
});
await t('vendedor vê pedidos mas não o espaço do entregador nem configurações; separador não vê pedidos; cliente não entra no painel', async () => {
  const v = await new Client().login('qa_vend'); assert.equal((await v.api('/r/pedidos?per_page=1')).status, 200);
  assert.equal((await v.api('/r/minhas-entregas')).status, 403); assert.equal((await v.api('/settings/config-horarios')).status, 403);
  const s = await new Client().login('qa_sep'); assert.equal((await s.api('/r/pedidos?per_page=1')).status, 403); assert.equal((await s.api('/r/agenda')).status, 403);
  const c = await new Client().login('qa_cliente'); assert.ok([401, 403].includes((await c.api('/r/pedidos')).status));
});
await t('vínculo usuário-motorista: só entregador e um por cadastro', async () => {
  const e = (uid, self) => wp(`echo ArchGTi\\Panel2\\Roles::linkError(${uid}, ${self}) ?? "ok";`);
  assert.match(e(uv, m2), /função Entregador/); assert.match(e(u1, m2), /outro motorista/); assert.equal(e(u1, m1), 'ok'); assert.equal(e(u2, m2), 'ok');
  assert.equal(wp(`echo ArchGTi\\Panel2\\Roles::myDriver(${u1});`), String(m1)); assert.equal(wp(`echo ArchGTi\\Panel2\\Roles::myDriver(${uv});`), '0');
});
await t('revogação imediata: remover a função fecha o acesso na próxima requisição', async () => {
  wp(`(new WP_User(${u1}))->set_role("customer"); echo 1;`);
  assert.ok([401, 403].includes((await d1.api('/r/minhas-entregas')).status));
});
await t('auditoria: atribuir e revogar função operacional gravam quem, em quem e qual função', async () => {
  const cnt = (act) => Number(wp(`global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".ArchGTi\\Panel2\\Audit::table()." WHERE resource='funcoes' AND action=%s AND object_id=%s AND fields='ag_vendedor'", "${act}", "${u1}"));`));
  const b1 = cnt('atribuir-funcao'), b2 = cnt('revogar-funcao');
  wp(`wp_set_current_user(1); (new WP_User(${u1}))->set_role("ag_vendedor"); echo 1;`); assert.equal(cnt('atribuir-funcao'), b1 + 1);
  wp(`wp_set_current_user(1); (new WP_User(${u1}))->remove_role("ag_vendedor"); echo 1;`); assert.equal(cnt('revogar-funcao'), b2 + 1);
  assert.equal(wp(`global $wpdb; echo (int)$wpdb->get_var("SELECT user_id FROM ".ArchGTi\\Panel2\\Audit::table()." WHERE resource='funcoes' ORDER BY id DESC LIMIT 1");`), '1', 'autor não registrado');
});
setMod('role-workspaces', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
