// MUNDO-207/208/209: rota, atraso/reagendamento e indicadores. Pedidos sintéticos; nenhum e-mail real.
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
const o1 = mk('motorista'), o2 = mk('motorista'), o3 = mk('motorista'); const dr = driver('Motorista Log');
const today = wp('echo wp_date("Y-m-d");'), tomorrow = wp('echo wp_date("Y-m-d", time()+86400);'), yest = wp('echo wp_date("Y-m-d", time()-86400);');
await t('rota do dia: paradas do mesmo motorista e dia, em ordem por CEP, sem ETA inventado', async () => {
  wp(`foreach([[${o1},"05000-000"],[${o2},"01000-000"],[${o3},"03000-000"]] as [$i,$z]){$o=wc_get_order($i);$o->set_shipping_postcode($z);$o->save();}`);
  for (const x of [o1, o2]) assert.equal((await act(x, 'atribuir', { driver: String(dr), day: tomorrow })).status, 200);
  const d = (await a.api('/r/entregas-loja/' + o1)).data; const p = JSON.stringify(d); const rt = p.slice(p.indexOf('Rota do dia'));
  assert.match(p, /Rota do dia/); const num = (x) => '#' + wp(`echo wc_get_order(${x})->get_order_number();`) + '"'; assert.ok(rt.indexOf(num(o2)) < rt.indexOf(num(o1)), 'ordem por CEP (01000 antes de 05000)'); assert.ok(!rt.includes(num(o3)), 'parada sem motorista vazou'); assert.match(p, /não é calculada/);
});
await t('rota manual: posição salva vence janela e CEP; janela confirmada vence CEP; concluídas separadas; origem e sem ETA', async () => {
  const [r1, r2, r3] = [mk('motorista'), mk('motorista'), mk('motorista')];
  wp(`foreach([[${r1},"01000-000"],[${r2},"02000-000"],[${r3},"03000-000"]] as [$i,$z]){$o=wc_get_order($i);$o->set_shipping_postcode($z);$o->save();} update_option("woocommerce_store_address","Rua Loja 10"); update_option("woocommerce_store_postcode","11000-000"); update_option("woocommerce_store_city","Santos");`);
  assert.equal((await act(r1, 'atribuir', { driver: String(dr), day: tomorrow, window: '' })).status, 200);
  assert.equal((await act(r2, 'atribuir', { driver: String(dr), day: tomorrow, window: 'manha' })).status, 200);
  assert.equal((await act(r3, 'atribuir', { driver: String(dr), day: tomorrow, window: 'manha' })).status, 200);
  const order = async (id) => { const j = JSON.stringify((await a.api('/r/entregas-loja/' + id)).data); const rt = j.slice(j.indexOf('Rota do dia')); return [r1, r2, r3].map((x) => [x, rt.indexOf('#' + wp(`echo wc_get_order(${x})->get_order_number();`) + '"')]).sort((p, q) => p[1] - q[1]).map((x) => x[0]); };
  assert.deepEqual((await order(r1)).filter((x) => x !== o1 && x !== o2), [r2, r3, r1], 'janela antes de sem janela, CEP entre iguais');
  assert.equal((await act(r1, 'rota-posicao', { pos: 1 })).status, 200);
  assert.deepEqual((await order(r1)).filter((x) => x !== o1 && x !== o2), [r1, r2, r3], 'manual vence');
  assert.equal((await act(r3, 'rota-posicao', { pos: 99 })).status, 200); assert.equal(wp(`echo wc_get_order(${r3})->get_meta("_ag_route_seq");`), '5', 'posição 99 vai para o fim');
  const j = JSON.stringify((await a.api('/r/entregas-loja/' + r1)).data); assert.match(j, /origin=Rua%20Loja%2010/); assert.match(j, /nenhum serviço de rotas/); assert.match(j, /planejada: \d+ · concluídas: 0/);
  assert.equal((await act(mk('flat_rate'), 'rota-posicao', { pos: 1 })).status, 404);
});
await t('atraso: dia passado sem encerrar fica ATRASADA e aparece no filtro; reagendar exige data futura e motivo, registra evento', async () => {
  wp(`$o=wc_get_order(${o2}); $o->update_meta_data("_ag_deliv_date","${yest}"); $o->save();`);
  const r = await list('?when=late'); assert.deepEqual(ids(r), [o2]); assert.match(r.items[0].stage, /ATRASADA/);
  assert.equal((await act(o2, 'reagendar', { day: yest, reason: 'rota' })).status, 422);
  assert.equal((await act(o2, 'reagendar', { day: today, reason: '' })).status, 422);
  assert.equal((await act(o2, 'reagendar', { day: tomorrow, reason: 'rota', note: 'Nova rota' })).status, 200);
  assert.deepEqual(ids(await list('?when=late')), []);
  assert.match(JSON.stringify((await a.api('/r/entregas-loja/' + o2)).data), /Reagendado/);
  assert.equal((await act(mk('flat_rate'), 'reagendar', { day: tomorrow, reason: 'rota' })).status, 404);
});
await t('indicadores: segmentação, tempos reais, tentativas, ocorrências, capacidade, custo e "indisponível" explícito', async () => {
  assert.equal((await act(o1, 'ocorrencia', { type: 'attempt_failed', reason: 'ausente', note: 'x' })).status, 200);
  const v = await a.api('/view/indicadores-entregas?periodo=30'); assert.equal(v.status, 200, JSON.stringify(v.data).slice(0, 200)); let s = JSON.stringify(v.data);
  for (const k of ['Entrega pela loja', 'Retirada', 'Transportadora', 'Tentativas frustradas', 'nenhum custo registrado', 'Capacidade', 'Motorista Log']) assert.ok(s.includes(k), 'faltou ' + k);
  assert.match(s, /sem janela confirmada concluída/);
  assert.equal((await act(o1, 'custo', { kind: 'combustivel', amount: '12,50' })).status, 200); assert.equal((await act(o1, 'custo', { kind: 'combustivel', amount: '0' })).status, 422);
  s = JSON.stringify((await a.api('/view/indicadores-entregas?periodo=30')).data); assert.match(s, /R\$ 12,50/);
  const only = JSON.stringify((await a.api('/view/indicadores-entregas?periodo=30&modo=pickup')).data); assert.match(only, /Sem entregas da loja no período/, 'filtro de modalidade vazou entregas da loja');
  const x = await a.api('/view/indicadores-entregas/actions/exportar', 'POST', { values: { periodo: '30', modo: '' } }); assert.equal(x.status, 200, JSON.stringify(x.data).slice(0, 200));
  const csv = Buffer.from(x.data.download.base64, 'base64').toString(); assert.match(csv, /^\uFEFFpedido,modalidade/); assert.match(csv, /12\.50/);
  const g = await new Client().login('gerente'); assert.ok([200, 403].includes((await g.api('/view/indicadores-entregas')).status));
});
await t('indicadores: custo de consultas medido e limitado (por pedido), denominadores explícitos', async () => {
  const m = wp('wp_set_current_user(1); ArchGTi\\Panel2\\Registry::all(); global $wpdb; $n=count(wc_get_orders(["limit"=>-1,"return"=>"ids","status"=>["processing","on-hold","completed"],"date_created"=>">".(time()-30*86400)])); $q=$wpdb->num_queries; $t=microtime(true); ap2_logistics_blocks(["periodo"=>"30"]); echo json_encode(["n"=>$n,"q"=>$wpdb->num_queries-$q,"ms"=>round((microtime(true)-$t)*1000)]);');
  const r = JSON.parse(m); console.log('     medido:', m); assert.ok(r.n > 0 && r.q <= 40 + 4 * r.n, `consultas acima do limite (base 40 + 4/pedido): ${r.q} para ${r.n} pedidos`); assert.ok(r.ms / r.n < 100, 'tempo por pedido acima do limite');
  const tr = wp('wp_set_current_user(1); ArchGTi\\Panel2\\Registry::all(); add_filter("ap2_log_max_orders", fn()=>3); $b=ap2_logistics_blocks(["periodo"=>"30"]); echo json_encode([ap2_log_state()["truncated"], str_contains(json_encode($b,JSON_UNESCAPED_UNICODE),"ATENÇÃO")]);'); assert.equal(tr, '[true,true]', 'teto atingido precisa ser sinalizado ao operador: ' + tr);
  const s = JSON.stringify((await a.api('/view/indicadores-entregas?periodo=30')).data); assert.match(s, /nunca zero fingido/); assert.match(s, /entrega\(s\) com janela confirmada|sem janela confirmada concluída/);
});
await t('saúde operacional: loja inteira, evidência com horário, impacto/ação, limite de tempo e alertas sem duplicar', async () => {
  wp('delete_transient("ap2_health_busy"); delete_option("ap2_health_snapshot");');
  let v = await a.api('/view/saude-operacional'); assert.equal(v.status, 200); assert.match(JSON.stringify(v.data), /Ainda não verificado/);
  const t0 = Date.now(); const r = await a.api('/view/saude-operacional/actions/verificar', 'POST', { values: {} }); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 200)); assert.ok(Date.now() - t0 < 40000, 'rodada passou do limite');
  assert.equal((await a.api('/view/saude-operacional/actions/verificar', 'POST', { values: {} })).status, 429, 'repetição imediata deve ser contida');
  v = await a.api('/view/saude-operacional'); const j = JSON.stringify(v.data);
  for (const k of ['Vitrine responde', 'Checkout responde', 'PagBank', 'Melhor Envio', 'Entrega própria (Delirevey)', 'Fila de e-mails', 'Catálogo publicado', 'Módulos prontos', 'Agendador', 'GlitchTip', 'Verificado ']) assert.ok(j.includes(k), 'faltou ' + k);
  assert.match(j, /Última rodada/); assert.doesNotMatch(j, /Ainda não verificado/);
  const keys = () => Number(wp('global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM ".ArchGTi\\Panel2\\Notifications::table()." WHERE event_key LIKE \'saude:%\'");'));
  const k1 = keys(); wp('delete_transient("ap2_health_busy"); ArchGTi\\Panel2\\Health::run(); echo 1;'); assert.equal(keys(), k1, 'alerta duplicado numa segunda rodada com o mesmo estado');
  assert.ok(Number(wp('echo (int) wp_next_scheduled("ap2_health_run");')) > 0, 'sem cron agendado');
  const g = await new Client().login('gerente'); assert.ok([200, 403].includes((await g.api('/view/saude-operacional')).status));
});
await t('saúde: falha isolada não alerta, confirmada alerta uma vez, recuperação avisa e histórico registra; erro vira não verificável', async () => {
  const q = (c) => wp(`global $wpdb; $l="%saude:cron:${c}%"; echo (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook='archpanel2_notify' AND (args LIKE %s OR extended_args LIKE %s)",$l,$l))+(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".ArchGTi\\Panel2\\Notifications::table()." WHERE event_key LIKE %s",$l));`);
  const run = () => wp('delete_transient("ap2_health_busy"); ArchGTi\\Panel2\\Health::run(); echo 1;');
  wp('$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["notifications"]=["on"=>true]; update_option("archpanel2_modules",$o); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}actionscheduler_actions WHERE hook=\'archpanel2_notify\' AND (args LIKE \'%saude:cron:%\' OR extended_args LIKE \'%saude:cron:%\')"); $wpdb->query("DELETE FROM ".ArchGTi\\Panel2\\Notifications::table()." WHERE event_key LIKE \'saude:cron:%\'"); echo 1;');
  // O agendador do laboratório não roda sozinho: tarefas atrasadas são uma falha real e reproduzível, sem simular nada.
  wp('delete_option("ap2_health_snapshot"); delete_option("ap2_health_history"); $c=_get_cron_array(); $c[time()-7200]=["lab_late_a"=>["x"=>["schedule"=>false,"args"=>[]]]]; $c[time()-7300]=["lab_late_b"=>["x"=>["schedule"=>false,"args"=>[]]]]; $c[time()-7400]=["lab_late_c"=>["x"=>["schedule"=>false,"args"=>[]]]]; $c[time()-7500]=["lab_late_d"=>["x"=>["schedule"=>false,"args"=>[]]]]; _set_cron_array($c); echo 1;');
  run(); assert.equal(Number(q('fail')), 0, 'alertou na primeira falha (falso positivo)');
  assert.equal(JSON.parse(wp('echo json_encode(get_option("ap2_health_snapshot")["checks"]["cron"]);')).state, 'fail', 'a falha precisa aparecer na tela mesmo sem alerta');
  run(); assert.equal(Number(q('fail')), 1, 'falha confirmada deveria alertar uma vez'); run(); run(); assert.equal(Number(q('fail')), 1, 'alerta duplicado');
  wp('$c=_get_cron_array(); foreach(array_keys($c) as $ts) if(is_int($ts) && $ts<time()-1800) unset($c[$ts]); _set_cron_array($c); echo 1;');
  const hist = Number(wp('echo count(ArchGTi\\Panel2\\Health::history());'));
  run(); assert.equal(Number(q('recuperado')), 1, 'sem aviso de recuperação'); run(); run(); assert.equal(Number(q('recuperado')), 1, 'recuperação duplicada');
  assert.ok(hist >= 1 && Number(wp('echo count(ArchGTi\\Panel2\\Health::history());')) > hist, 'histórico não registrou queda e recuperação');
  assert.match(JSON.stringify((await a.api('/view/saude-operacional')).data), /Histórico/);
});
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
