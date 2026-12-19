// MUNDO-206: conferência de separação e trava de despacho. Pedidos sintéticos; sem estoque, pagamento ou e-mail reais.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 600)); } };
const a = await new Client().login('admin');
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const mk = (method, status = 'processing', n = 2) => JSON.parse(wp(`$o=wc_create_order(); $o->set_status("${status}"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $o->add_item($i);
 $ids=[]; for($k=1;$k<=${n};$k++){ $p=new WC_Product_Simple(); $p->set_name("Item QA $k"); $p->set_sku("PK-".wp_generate_password(6,false)); $p->set_regular_price(10); $p->save(); $o->add_product($p,$k); }
 $o->save(); echo json_encode(["id"=>$o->get_id(),"lines"=>array_keys(ArchGTi\\Panel2\\Packing::lines($o)),"skus"=>array_column(ArchGTi\\Panel2\\Packing::lines($o),"sku")]);`));
const act = (id, k, v = {}) => a.api(`/r/separacao/${id}/actions/${k}`, 'POST', { values: v, confirm: true });
const track = (id, type) => a.api(`/r/pedidos/${id}/actions/rastreio`, 'POST', { values: { type } });
const full = (o, c = 'ok') => Object.fromEntries(o.lines.map((l) => ['i' + l, c]));
const stock = (o) => wp(`$o=wc_get_order(${o.id}); echo implode(",",array_map(fn($i)=>$i->get_product()->get_stock_quantity()??"n",$o->get_items()));`);
setMod('tracking', true); setMod('own-delivery', true); setMod('agenda', true);
await t('desligado: despacho não exige conferência; ligado: exige', async () => {
  setMod('packing-checklist', false); const o = mk('flat_rate'); assert.equal((await track(o.id, 'shipped')).status, 200);
  setMod('packing-checklist', true); const p = mk('flat_rate'); const r = await track(p.id, 'shipped'); assert.equal(r.status, 409); assert.match(JSON.stringify(r.data), /confer/i);
});
await t('só pedido pago é elegível; pendente e cancelado não entram nem conferem', async () => {
  const pend = mk('flat_rate', 'pending'); const r = await act(pend.id, 'conferir', full(pend)); assert.ok([404, 409, 403].includes(r.status), String(r.status));
  const ids = (await a.api('/r/separacao?per_page=100')).data.items.map((x) => Number(x.id)); assert.ok(!ids.includes(pend.id));
});
await t('conferência exige todos os itens, rejeita SKU alheio, valida peso; divergência mantém bloqueio', async () => {
  const o = mk('flat_rate'); const partial = full(o); delete partial['i' + o.lines[0]];
  assert.equal((await act(o.id, 'conferir', partial)).status, 422);
  assert.equal((await act(o.id, 'conferir', { ...full(o), scan: 'NAO-EXISTE' })).status, 422);
  assert.equal((await act(o.id, 'conferir', { ...full(o), weight: '-3' })).status, 422);
  assert.equal((await act(o.id, 'conferir', { ...full(o), weight: '1,5', length: '30', width: '20', height: '10', package: 'Caixa M', scan: o.skus[0] })).status, 200);
  const g = (await a.api('/r/separacao/' + o.id)).data; assert.equal(g.values._status, 'packed');
  assert.equal((await track(o.id, 'shipped')).status, 200); // liberado
  const d = mk('flat_rate'); const div = full(d); div['i' + d.lines[1]] = 'falta';
  assert.equal((await act(d.id, 'conferir', div)).status, 200); assert.equal((await a.api('/r/separacao/' + d.id)).data.values._status, 'divergence');
  assert.equal((await track(d.id, 'shipped')).status, 409);
});
await t('exceção de gestor libera com motivo auditado; reabrir bloqueia de novo; sem baixa de estoque', async () => {
  const o = mk('motorista'); const before = stock(o);
  assert.equal((await act(o.id, 'excecao', { reason: 'curto' })).status, 422);
  assert.equal((await act(o.id, 'excecao', { reason: 'Cliente retirou item avariado, gestor conferiu pessoalmente' })).status, 200);
  assert.equal(wp(`echo ArchGTi\\Panel2\\Packing::cleared(wc_get_order(${o.id}))?"y":"n";`), 'y'); assert.equal(wp(`echo wc_get_order(${o.id})->get_meta("_ag_pack")["exception"]["by"];`) > '0', true);
  const r = await a.api(`/r/entregas-loja/${o.id}/actions/ocorrencia`, 'POST', { values: { type: 'out_for_delivery' } }); assert.doesNotMatch(JSON.stringify(r.data), /confer/i); // a trava de separação não barra; sem motorista a recusa vem de outra regra
  assert.equal((await act(o.id, 'reabrir')).status, 200); assert.equal((await a.api('/r/separacao/' + o.id)).data.values._status, 'pending'); assert.equal(stock(o), before);
});
await t('cancelar o pedido invalida a liberação do despacho', async () => {
  const o = mk('flat_rate'); await act(o.id, 'conferir', { ...full(o), weight: '1' }); wp(`$x=wc_get_order(${o.id}); $x->set_status("on-hold"); $x->save(); echo 1;`);
  assert.equal(wp(`echo ArchGTi\\Panel2\\Packing::cleared(wc_get_order(${o.id}))?"y":"n";`), 'n');
});
await t('retirada: pronta para retirar também exige a conferência', async () => {
  const o = mk('local_pickup'); assert.equal((await a.api(`/r/retiradas/${o.id}/actions/pronto`, 'POST', { values: {}, confirm: true })).status, 409);
  await act(o.id, 'conferir', { ...full(o), weight: '1' }); assert.equal((await a.api(`/r/retiradas/${o.id}/actions/pronto`, 'POST', { values: {}, confirm: true })).status, 200);
});
await t('concorrência: conferências simultâneas não duplicam nem quebram; despacho e conferência não baixam estoque', async () => {
  const o = mk('flat_rate'); wp(`foreach(wc_get_order(${o.id})->get_items() as $i){$p=$i->get_product();$p->set_manage_stock(true);$p->set_stock_quantity(10);$p->save();} echo 1;`);
  const before = stock(o); const body = { ...full(o), weight: '1' };
  const rs = await Promise.all(Array.from({ length: 6 }, () => act(o.id, 'conferir', body)));
  assert.ok(rs.every((r) => [200, 409].includes(r.status)), rs.map((r) => r.status).join());
  assert.ok(rs.some((r) => r.status === 200));
  assert.equal((await a.api('/r/separacao/' + o.id)).data.values._status, 'packed');
  assert.equal((await track(o.id, 'shipped')).status, 200);
  const rr = await Promise.all([act(o.id, 'reabrir'), act(o.id, 'reabrir'), act(o.id, 'conferir', body)]);
  assert.ok(rr.every((r) => r.status < 500), rr.map((r) => r.status).join());
  assert.equal(stock(o), before);
});
setMod('packing-checklist', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
