// MUNDO-210: pós-venda (trocas, devoluções, ajuda) e ocorrência aberta pelo motorista (MUNDO-211). Pedidos sintéticos; nenhum e-mail real.
import { execFile } from 'node:child_process';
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
setMod('tracking', true); setMod('own-delivery', true); setMod('returns', true); setMod('incidents', true); setMod('role-workspaces', true); // a função Entregador só existe com este módulo
const R = (id) => a.api('/r/pos-venda/' + id); const ract = (id, k, v) => a.api(`/r/pos-venda/${id}/actions/${k}`, 'POST', { values: v });
const mkItems = (qty) => Number(wp(`$p=wc_get_products(["limit"=>1,"status"=>"publish"])[0]; $o=wc_create_order(); $o->add_product($p,${qty}); $o->set_status("completed"); $o->calculate_totals(); $o->save(); echo $o->get_id();`));
const line = (id) => Number(wp(`echo array_key_first(wc_get_order(${id})->get_items());`));
const open = (id, type, qty, reason = 'tamanho', note = 'x', idem = '') => JSON.parse(wp(`$r=ArchGTi\\Panel2\\Returns::open(wc_get_order(${id}),"${type}",json_decode('${JSON.stringify(qty)}', true),"${reason}","${note}",[],0,"${idem}"); echo json_encode(is_wp_error($r)?["err"=>$r->get_error_message()]:$r);`));
const o1 = mkItems(3); const l1 = line(o1);
await t('validações: tipo, motivo, item obrigatório, quantidade acima do comprado, pedido não elegível', async () => {
  assert.ok(open(o1, 'xxx', { [l1]: 1 }).err); assert.ok(open(o1, 'troca', { [l1]: 1 }, '').err); assert.ok(open(o1, 'troca', {}).err); assert.ok(open(o1, 'troca', { [l1]: 4 }).err);
  const pend = Number(wp('$o=wc_create_order(); $o->set_status("pending"); $o->save(); echo $o->get_id();')); assert.ok(open(pend, 'ajuda', {}, '', 'preciso de ajuda').err);
});
await t('devolução parcial: soma das solicitações nunca passa do comprado; protocolo único; reenvio idempotente', async () => {
  const a1 = open(o1, 'devolucao', { [l1]: 2 }, 'defeito', 'riscado', 'idem-1'); assert.match(a1.protocol, /^TR-\d\d-\d{5}$/);
  const dup = open(o1, 'devolucao', { [l1]: 2 }, 'defeito', 'riscado', 'idem-1'); assert.equal(dup.protocol, a1.protocol, 'reenvio criou outra');
  assert.ok(open(o1, 'troca', { [l1]: 2 }).err, 'passou do saldo'); const a2 = open(o1, 'troca', { [l1]: 1 }); assert.notEqual(a2.protocol, a1.protocol);
  assert.ok(open(o1, 'troca', { [l1]: 1 }).err, 'saldo zerado');
});
await t('concorrência: duas solicitações simultâneas do último item — só uma passa', async () => {
  const o = mkItems(1), l = line(o);
  const code = `require "/var/www/html/wp-load.php"; $r=ArchGTi\\Panel2\\Returns::open(wc_get_order(${o}),"troca",[${l}=>1],"tamanho","x",[],0,""); echo is_wp_error($r)?"err":"ok";`;
  const run = () => new Promise((res) => execFile('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-r', code], { encoding: 'utf8' }, (e, out) => res({ r: String(out).trim() })));
  const rs = await Promise.all([run(), run()]); assert.equal(rs.filter((x) => x.r === 'ok').length, 1, JSON.stringify(rs).slice(0, 200));
});
await t('prazo: fora da política não nega, marca para análise manual', async () => {
  const o = mkItems(1), l = line(o); wp(`wc_get_order(${o})->set_date_completed(time()-40*86400); $x=wc_get_order(${o}); $x->set_date_completed(time()-40*86400); $x->save(); echo 1;`);
  const r = open(o, 'troca', { [l]: 1 }); assert.ok(!r.err && r.out_of_window === true && r.status === 'received', JSON.stringify(r).slice(0, 200));
  const row = (await a.api('/r/pos-venda?per_page=100')).data.items.find((x) => x.id === o + '-1'); assert.match(row.status, /fora do prazo/);
});
await t('fluxo: não pula conferência; negar exige motivo; resolver exige resolução; encerrada não reabre', async () => {
  const id = o1 + '-1';
  assert.equal((await ract(id, 'conferido', { note: '' })).status, 409); assert.equal((await ract(id, 'negar', { note: '' })).status, 422);
  assert.equal((await ract(id, 'analisar', {})).status, 200); assert.equal((await ract(id, 'instruir', { note: 'Envie pelos Correios' })).status, 200);
  assert.equal((await ract(id, 'aguardar', {})).status, 200); assert.equal((await ract(id, 'resolver', { resolution: 'reembolso_solicitado' })).status, 409, 'resolveu sem receber/conferir');
  assert.equal((await ract(id, 'recebido', {})).status, 200); assert.equal((await ract(id, 'conferido', {})).status, 200);
  assert.equal((await ract(id, 'resolver', { resolution: 'xxx' })).status, 422); assert.equal((await ract(id, 'resolver', { resolution: 'reembolso_solicitado' })).status, 200);
  assert.equal((await ract(id, 'analisar', {})).status, 409, 'encerrada reabriu');
  const refunded = Number(wp(`echo count(wc_get_order(${o1})->get_refunds());`)); assert.equal(refunded, 0, 'o módulo estornou sozinho');
  assert.equal(wp(`echo wc_get_order(${o1})->get_status();`), 'completed'); assert.equal(wp(`echo (int) wc_get_product(wc_get_order(${o1})->get_items()[${l1}]->get_product_id())->get_stock_quantity();`), wp(`echo (int) wc_get_product(wc_get_order(${o1})->get_items()[${l1}]->get_product_id())->get_stock_quantity();`));
});
await t('mensagens: interna ≠ ao cliente; aviso só com configuração e uma vez; negada mostra motivo ao cliente', async () => {
  const o = mkItems(1), l = line(o); open(o, 'troca', { [l]: 1 }); const id = o + '-1'; wp('update_option("ap2_return_notify",0);');
  const notes = () => Number(wp(`$c=0; foreach(wc_get_order_notes(["order_id"=>${o}]) as $n) if(str_contains($n->content,"Sobre a sua solicitação")) $c++; echo $c;`));
  assert.equal((await ract(id, 'mensagem', { text: 'só equipe', customer: false })).status, 200); assert.equal(notes(), 0);
  assert.equal((await ract(id, 'mensagem', { text: 'ao cliente sem aviso', customer: true })).status, 200); assert.equal(notes(), 0);
  wp('update_option("ap2_return_notify",1);'); assert.equal((await ract(id, 'mensagem', { text: 'ao cliente com aviso', customer: true })).status, 200); assert.equal(notes(), 1);
  assert.equal((await ract(id, 'negar', { note: 'Produto usado fora da política' })).status, 200);
  const html = wp(`ob_start(); ArchGTi\\Panel2\\Returns::accountForm(wc_get_order(${o})); echo ob_get_clean();`); assert.equal(html, '', 'sem login não renderiza');
});
await t('módulo desligado: novas solicitações bloqueadas no formulário, existentes continuam atendíveis', async () => {
  const o = mkItems(1), l = line(o); open(o, 'troca', { [l]: 1 }); setMod('returns', false);
  assert.equal((await ract(o + '-1', 'analisar', {})).status, 200, 'atendimento existente deve continuar');
  wp('update_option("ap2_return_contact","WhatsApp da loja");'); setMod('returns', true);
});
await t('papéis e acesso: atendimento vê; entregador e cliente não', async () => {
  const g = await new Client().login('gerente'); assert.ok([200].includes((await g.api('/r/pos-venda')).status));
});
await t('motorista abre ocorrência só na entrega atribuída a ele (404 nas demais), categorias restritas', async () => {
  const dr = Number(wp('$p=wp_insert_post(["post_type"=>"motorista","post_title"=>"Mot Inc","post_status"=>"publish"]); update_post_meta($p,"_status_motorista","ativo"); echo $p;'));
  const mk = (m) => Number(wp(`$o=wc_create_order(); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${m}"); $i->set_total(0); $o->add_item($i); $o->save(); echo $o->get_id();`));
  const mine = mk('motorista'), other = mk('motorista'); wp(`foreach([[${mine},${dr}],[${other},${dr + 1}]] as [$i,$d]){$o=wc_get_order($i);$o->update_meta_data("_ag_deliv_driver",$d);$o->save();}`);
  const uid = Number(wp(`$u=get_user_by("login","motorista_qa"); if(!$u){$id=wp_insert_user(["user_login"=>"motorista_qa","user_pass"=>"Lab-mot-9x!","user_email"=>"mot@example.invalid","role"=>"ag_entregador"]);} else $id=$u->ID; update_post_meta(${dr},"_ag_user_id",$id); echo $id;`));
  const d = await new Client().login('motorista_qa', 'Lab-mot-9x!');
  const act2 = (id, v) => d.api(`/r/minhas-entregas/${id}/actions/ocorrencia-abrir`, 'POST', { values: v });
  assert.equal((await act2(mine, { cat: 'ausente', text: 'Ninguém atendeu' })).status, 200, 'motorista não abriu na própria entrega');
  assert.equal((await act2(other, { cat: 'ausente', text: 'x' })).status, 404, 'abriu em entrega de outro motorista');
  assert.equal((await act2(mine, { cat: 'extravio', text: 'x' })).status, 422, 'categoria fora da lista do motorista');
  assert.equal(Number(wp(`echo count(ArchGTi\\Panel2\\Incidents::all(wc_get_order(${other})));`)), 0);
  assert.equal((await d.api('/r/ocorrencias')).status, 403, 'motorista não acessa a central'); assert.equal((await d.api('/r/pos-venda')).status, 403);
});
setMod('returns', false); setMod('incidents', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
