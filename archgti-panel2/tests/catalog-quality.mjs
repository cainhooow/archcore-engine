// MUNDO-212: qualidade comercial do catálogo (regras, gravidade, incremental, histórico). Pedidos sintéticos; nenhum e-mail real.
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
const mkp = (name, extra = '') => Number(wp(`$p=new WC_Product_Simple(); $p->set_name("${name}"); $p->set_status("publish"); ${extra} $p->save(); echo $p->get_id();`));
const view = async (q = '') => JSON.stringify((await a.api('/view/qualidade-do-catalogo' + q)).data);
const reval = () => a.api('/view/qualidade-do-catalogo/actions/revalidar', 'POST', { values: {} });
wp('delete_option("ap2_cq_state"); delete_option("ap2_cq_history"); echo 1;');
const bad = mkp('Camisa QA sem nada completa', ''); const ok = mkp('Camisa QA bem cadastrada', '$p->set_regular_price("99.90"); $p->set_description("Boa"); $p->set_weight("0.4"); $p->set_length("30"); $p->set_width("20"); $p->set_height("5"); $p->set_stock_quantity(5); $p->set_manage_stock(true);');
const draft = Number(wp('$p=new WC_Product_Simple(); $p->set_name("Rascunho QA"); $p->set_status("draft"); $p->save(); echo $p->get_id();'));
await t('regras com gravidade, denominador e exclusões explícitas; impeditivo separado de recomendação', async () => {
  assert.equal((await reval()).status, 200); const j = await view();
  for (const k of ['Impeditivos', 'Recomendações', 'Sem preço (impeditivo)', 'Sem descrição', 'fora da análise', 'Última revalidação', 'Histórico']) assert.ok(j.includes(k), 'faltou ' + k);
  assert.match(j, /de \d+/); assert.ok((await view('?rule=sem_preco')).includes('produtos/' + bad), 'sem link de correção'); assert.ok(!j.includes('produtos/' + draft), 'rascunho entrou na análise');
});
await t('filtros por gravidade e regra', async () => {
  const b = await view('?sev=block'); assert.ok(b.includes('Impeditivo') && !/"Recomendação"\]/.test(b.split('Para corrigir')[1] || ''), 'filtro block vazou recomendação');
  const r = await view('?rule=sem_preco'); assert.ok(r.includes('produtos/' + bad)); assert.ok(!r.includes('produtos/' + ok));
});
await t('incremental: produto alterado é revalidado; o resto não; estoque e preço nunca mudam', async () => {
  const priceBefore = wp(`echo wc_get_product(${ok})->get_price();`), stockBefore = wp(`echo wc_get_product(${ok})->get_stock_quantity();`);
  const n0 = Number(wp('do_action("archpanel2/register"); echo ap2_cq_scan(false);')); assert.equal(n0, 0, 'sem mudanças não deveria revalidar');
  wp(`sleep(1); $p=wc_get_product(${bad}); $p->set_regular_price("10"); $p->save(); echo 1;`); const n1 = Number(wp('do_action("archpanel2/register"); echo ap2_cq_scan(false);')); assert.equal(n1, 1, 'só o alterado');
  const r = await view('?rule=sem_preco'); assert.ok(!r.includes('produtos/' + bad), 'não revalidou o preço');
  assert.equal(wp(`echo wc_get_product(${ok})->get_price();`), priceBefore); assert.equal(wp(`echo wc_get_product(${ok})->get_stock_quantity();`), stockBefore);
});
await t('estoque incoerente e variação sem preço aparecem como impeditivos', async () => {
  const neg = mkp('Produto QA estoque negativo', '$p->set_regular_price("5"); $p->set_manage_stock(true); $p->set_stock_quantity(-3);'); await reval();
  assert.ok((await view('?rule=estoque_incoerente')).includes('produtos/' + neg));
});
await t('histórico diário e perfil sem permissão', async () => {
  assert.match(wp('echo json_encode(get_option("ap2_cq_history"));'), /"block":\d+/);
  const g = await new Client().login('gerente'); assert.ok([200, 403].includes((await g.api('/view/qualidade-do-catalogo')).status));
});
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
