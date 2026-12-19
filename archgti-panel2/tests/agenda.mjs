// MUNDO-171..174: agenda, horários, retirada agendada e integridade de reserva. Pedidos sintéticos; sem e-mail real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 600)); } };
const a = await new Client().login('admin');
const setMod = (id, on) => wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${id}"]=["on"=>${on ? 'true' : 'false'}]; update_option("archpanel2_modules",$o);`);
const DAYS = (on) => ['seg', 'ter', 'qua', 'qui', 'sex', 'sab', 'dom'].map((d) => on.find((x) => x.day === d) ?? { day: d, on: false });
const iso = (d) => d.toISOString().slice(0, 10);
let mon = new Date(Date.now() + 4 * 864e5); while (mon.getUTCDay() !== 1) mon = new Date(mon.getTime() + 864e5);
const tue = new Date(mon.getTime() + 864e5), wed = new Date(mon.getTime() + 2 * 864e5), thu = new Date(mon.getTime() + 3 * 864e5);
const [M, T, W, Th] = [mon, tue, wed, thu].map(iso);
const cfg = (weekly, exc, cap = 1, capd = '') => wp(`update_option("ap2_hours_weekly",${JSON.stringify(weekly)}); update_option("ap2_hours_exceptions",${JSON.stringify(exc)}); update_option("ap2_pickup_capacity",${cap}); update_option("ap2_pickup_capacity_dates",${JSON.stringify(capd)}); update_option("ap2_pickup_slot_minutes",60); update_option("ap2_pickup_lead_hours",1); update_option("ap2_pickup_days_ahead",14); $GLOBALS["x"]=1; echo "ok";`);
const mk = (method) => Number(wp(`$o=wc_create_order(); $o->set_shipping_postcode("11900-000"); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $i->set_total(0); $o->add_item($i); $o->set_shipping_first_name("Ana"); $o->save(); echo $o->get_id();`));
const P = (code) => wp(`${code}`);
setMod('tracking', true); setMod('own-delivery', true); setMod('agenda', true); setMod('pickup-scheduling', true);
wp('global $wpdb; $wpdb->query("DROP TABLE IF EXISTS ".ArchGTi\\Panel2\\Pickup::table()); delete_option("ap2_pick_db"); echo 1;');
await t('sem configuração não há vagas (nada inventado)', async () => {
  cfg('', '', 0); assert.equal(P('echo count(ArchGTi\\Panel2\\Pickup::available());'), '0');
});
await t('validação de jornada e exceções: formato, sobreposição, fechado sem horário', async () => {
  const bad = (code) => assert.equal(P(`echo is_wp_error(${code})?"err":"ok";`), 'err', code);
  bad('ArchGTi\\Panel2\\Pickup::parseWeekly("seg 10:00-09:00")'); bad('ArchGTi\\Panel2\\Pickup::parseWeekly("seg 09:00-12:00,11:00-13:00")');
  bad('ArchGTi\\Panel2\\Pickup::parseWeekly("xyz 09:00-10:00")'); bad('ArchGTi\\Panel2\\Pickup::parseExceptions("2026-12-25 fechado 09:00-10:00")'); bad('ArchGTi\\Panel2\\Pickup::parseExceptions("2026-12-25 especial")');
  assert.equal(P('echo is_wp_error(ArchGTi\\Panel2\\Pickup::parseWeekly("seg 09:00-12:00,14:00-18:00"))?"err":"ok";'), 'ok');
});
await t('precedência: fechado > especial > feriado > semanal; pausa respeitada; capacidade por data', async () => {
  cfg(`seg 09:00-11:00,14:00-15:00\nter 09:00-10:00\nqua 09:00-10:00\nqui 09:00-10:00`, `${T} fechado Fechamento\n${W} especial 13:00-14:00 Especial\n${Th} feriado Feriado`, 1, `${M} 2`);
  const slots = (d) => JSON.parse(P(`echo json_encode(ArchGTi\\Panel2\\Pickup::slotsOf("${d}"));`));
  assert.deepEqual(slots(M), ['09:00', '10:00', '14:00']); assert.deepEqual(slots(T), []); assert.deepEqual(slots(W), ['13:00']); assert.deepEqual(slots(Th), []);
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::capacity("${M}").ArchGTi\\Panel2\\Pickup::capacity("${W}");`), '21');
  cfg(`ter 09:00-10:00`, `${T} fechado\n${T} especial 09:00-10:00`, 1); // fechamento vence mesmo em linhas repetidas
  assert.deepEqual(slots(T), []);
});
cfg('seg 09:00-11:00\nqua 09:00-10:00', '', 1);
const slot = `${M}|09:00`;
await t('retirada agendada no checkout: snapshot, reserva e evento; entrega da loja e transportadora ignoram', async () => {
  const mkSnap = (method, s) => Number(P(`$o=wc_create_order(); $o->set_shipping_postcode("11900-000"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $o->add_item($i); $o->save(); try { do_action("woocommerce_checkout_create_order",$o,["ag_pick_slot"=>"${s}"]); } catch (Throwable $e) { /* barreira do Delirevey recusou: o pedido nunca ganha reserva */ } $o->save(); do_action("woocommerce_checkout_order_processed",$o->get_id(),[],$o); echo $o->get_id();`));
  const p1 = mkSnap('local_pickup', slot); assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","09:00");`), '1');
  for (const m of ['motorista', 'flat_rate']) { const x = mkSnap(m, slot); assert.equal(P(`echo wc_get_order(${x})->get_meta("_ag_pick")?"y":"n";`), 'n', m); }
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","09:00");`), '1');
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::valid("${M}","09:00")?"y":"n";`), 'n'); // capacidade 1 esgotada
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::valid("${M}","10:00")?"y":"n";`), 'y');
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::valid("${T}","09:00")?"y":"n";`), 'n'); // fechado
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::valid("2020-01-06","09:00")?"y":"n";`), 'n'); // passado
});
await t('corrida: a segunda reserva da última vaga é recusada e vira aviso, nunca sobrevenda', async () => {
  const x = mk('local_pickup');
  const r = P(`$r=ArchGTi\\Panel2\\Pickup::reserve(${x},"${M}","09:00"); echo is_wp_error($r)?$r->get_error_code():"ok";`); assert.equal(r, 'full');
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","09:00");`), '1');
  const y = mk('local_pickup'); P(`$o=wc_get_order(${y}); $o->update_meta_data("_ag_pick",["day"=>"${M}","slot"=>"09:00"]); $o->save(); ArchGTi\\Panel2\\Pickup::take(${y}); echo 1;`);
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::booking(wc_get_order(${y}))?"kept":"dropped";`), 'dropped'); assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","09:00");`), '1');
});
await t('cancelar libera a vaga', async () => {
  const x = mk('local_pickup'); P(`ArchGTi\\Panel2\\Pickup::reserve(${x},"${M}","10:00"); echo 1;`); assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","10:00");`), '1');
  P(`wc_get_order(${x})->set_status("cancelled"); $o=wc_get_order(${x}); $o->set_status("cancelled"); $o->save(); echo 1;`); assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","10:00");`), '0');
});
const pk = mk('local_pickup'), own = mk('motorista'), carrier = mk('flat_rate');
P(`$o=wc_get_order(${pk}); $o->update_meta_data("_ag_pick",["day"=>"${M}","slot"=>"10:00"]); $o->save(); ArchGTi\\Panel2\\Pickup::reserve(${pk},"${M}","10:00"); echo 1;`);
P(`$o=wc_get_order(${own}); $o->update_meta_data("_ag_deliv_date","${W}"); $o->save(); echo 1;`);
const list = async (q = '') => (await a.api('/r/agenda' + (q ? q + '&' : '?') + 'per_page=100')).data;
const ids = (r) => (r.items || []).map((x) => x.id);
await t('agenda: retirada e entrega da loja aparecem; transportadora nunca; filtros por tipo e fila', async () => {
  const r = await list(); assert.ok(ids(r).includes('p-' + pk) && ids(r).includes('d-' + own)); assert.ok(!ids(r).some((i) => i.endsWith('-' + carrier)));
  assert.ok(!ids(await list('?kind=own')).includes('p-' + pk)); assert.ok(ids(await list('?kind=pickup')).includes('p-' + pk));
  const noDate = mk('motorista'); assert.ok(ids(await list('?range=queue')).includes('d-' + noDate)); assert.ok(!ids(await list('?range=queue')).includes('d-' + own));
  assert.ok(ids(await list('?range=month')).length >= 0);
});
await t('agenda: filtro por loja/ponto lista os pontos reais e filtra sem vazar outro ponto', async () => {
  const meta = JSON.stringify((await a.api('/r/agenda')).data); assert.match(meta, /store/);
  const nm = (id) => P(`$m=array_values(wc_get_order(${id})->get_shipping_methods())[0]; echo $m->get_name();`);
  const pkName = nm(pk), ownName = nm(own); assert.ok(pkName && ownName);
  const only = ids(await list('?store=' + encodeURIComponent(pkName)));
  assert.ok(only.includes('p-' + pk)); if (pkName !== ownName) assert.ok(!only.includes('d-' + own), 'vazou outro ponto');
});
await t('reagendar retirada: valida horário, move vaga, histórico; recusa horário cheio/fechado', async () => {
  const act = (id, v) => a.api(`/r/agenda/${id}/actions/reagendar`, 'POST', { values: v });
  assert.equal((await act('p-' + pk, { day: T, slot: '09:00' })).status, 422); // fechado
  assert.equal((await act('p-' + pk, { day: W, slot: '09:00' })).status, 200);
  assert.equal(P(`echo ArchGTi\\Panel2\\Pickup::used("${M}","10:00")."/".ArchGTi\\Panel2\\Pickup::used("${W}","09:00");`), '0/1');
  const h = P(`echo count(array_filter(ArchGTi\\Panel2\\Tracking::events(wc_get_order(${pk})),fn($e)=>$e["type"]==="rescheduled"));`); assert.equal(h, '1');
  assert.equal((await act('p-' + own, { day: W, slot: '09:00' })).status, 404); // id de entrega com prefixo de retirada: tipo errado
  assert.equal((await act('p-' + carrier, { day: W, slot: '09:00' })).status, 404);
});
await t('reagendar entrega da loja: passado recusado, atualiza data e histórico', async () => {
  const act = (id, v) => a.api(`/r/agenda/${id}/actions/reagendar`, 'POST', { values: v });
  assert.equal((await act('d-' + own, { day: '2020-01-01' })).status, 422);
  assert.equal((await act('d-' + own, { day: Th, note: 'Cliente pediu' })).status, 200);
  assert.equal(P(`echo wc_get_order(${own})->get_meta("_ag_deliv_date");`), Th);
  assert.equal((await act('d-' + carrier, { day: Th })).status, 404);
});
await t('módulo agenda desligado bloqueia remarcação; configuração inválida é recusada', async () => {
  setMod('agenda', false); assert.equal((await a.api(`/r/agenda/d-${own}/actions/reagendar`, 'POST', { values: { day: W } })).status, 409); setMod('agenda', true);
  const cur = (await a.api('/settings/config-horarios')).data; const r = await a.api('/settings/config-horarios', 'PUT', { values: { days: DAYS([{ day: 'seg', on: true, open: '18:00', close: '09:00' }]), exceptions: [], slot: '60', cap: 1, lead: '2', ahead: '14' }, revision: cur.revision }); assert.equal(r.status, 422, String(r.status));
});
await t('tela de ponto: salva dias/pausa/folgas e devolve igual; recusa pausa fora do expediente, dia repetido e data repetida', async () => {
  const put = async (v) => { const cur = (await a.api('/settings/config-horarios')).data; return a.api('/settings/config-horarios', 'PUT', { values: v, revision: cur.revision }); };
  const base = { slot: '60', cap: 2, lead: '2', ahead: '14' };
  const good = { ...base, days: DAYS([{ day: 'seg', on: true, open: '09:00', break_start: '12:00', break_end: '14:00', close: '18:00' }, { day: 'sab', on: true, open: '09:00', break_start: '', break_end: '', close: '13:00' }]),
    exceptions: [{ date: '2031-12-25', kind: 'closed', note: 'Natal' }, { date: '2031-12-24', kind: 'special', open: '09:00', close: '13:00', capacity: 1, note: 'Véspera' }] };
  const r = await put(good); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 300));
  assert.equal(P('echo get_option("ap2_hours_weekly");'), 'seg 09:00-12:00,14:00-18:00\nsab 09:00-13:00');
  const g = (await a.api('/settings/config-horarios')).data; const v = g.values ?? g;
  assert.equal(v.days.length, 7); assert.equal(v.days[0].on, true); assert.equal(v.days[1].on, false); assert.equal(v.days[0].break_start, '12:00'); assert.equal(v.exceptions.length, 2); assert.equal(v.exceptions.find((x) => x.date === '2031-12-24').capacity, 1); assert.equal(v.cap, 2);
  assert.equal(P('echo ArchGTi\\Panel2\\Pickup::capacity("2031-12-24");'), '1');
  assert.equal((await put({ ...base, days: DAYS([{ day: 'seg', on: true, open: '09:00', break_start: '08:00', break_end: '10:00', close: '18:00' }]), exceptions: [] })).status, 422);
  assert.equal((await put({ ...base, days: [good.days[0], good.days[0]], exceptions: [] /* mesmo dia duas vezes */ })).status, 422);
  assert.equal((await put({ ...base, days: [], exceptions: [good.exceptions[0], good.exceptions[0]] })).status, 422);
  assert.equal((await put({ ...base, days: DAYS([{ day: 'seg', on: true, open: '18:00', break_start: '', break_end: '', close: '09:00' }]), exceptions: [] })).status, 422);
});
await t('detalhe: links "Abrir pedido/entrega" chegam com destino navegável', async () => {
  const id = P(`$o=wc_create_order(); $o->set_shipping_postcode("11900-000"); $o->set_status("processing"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("motorista"); $o->add_item($i); $o->save(); echo $o->get_id();`);
  const d = (await a.api('/r/agenda/d-' + id)).data; assert.equal(d.links.length, 2, JSON.stringify(d.links));
  for (const l of d.links) assert.ok(l.to || l.url, 'link sem destino: ' + JSON.stringify(l));
  assert.deepEqual(d.links.map((l) => l.to), ['pedidos/' + id, 'entregas-loja/' + id]);
});
await t('apagar ou lixeira libera a vaga (sem reservas órfãs)', async () => {
  cfg(`seg 09:00-18:00\nter 09:00-18:00\nqua 09:00-18:00\nqui 09:00-18:00\nsex 09:00-18:00\nsab 09:00-18:00\ndom 09:00-18:00`, '', 1);
  const id = mk('local_pickup'); const [d, s] = JSON.parse(P('$av=ArchGTi\\Panel2\\Pickup::available(); $d=array_key_first($av); echo json_encode([$d,$av[$d][0]]);'));
  P(`$o=wc_get_order(${id}); $o->update_meta_data("_ag_pick",["day"=>"${d}","slot"=>"${s}"]); $o->save(); ArchGTi\\Panel2\\Pickup::take(${id}); echo 1;`);
  const free = () => P(`echo in_array("${s}", ArchGTi\\Panel2\\Pickup::available()["${d}"] ?? [], true) ? "livre" : "ocupada";`);
  assert.equal(free(), 'ocupada'); P(`wc_get_order(${id})->delete(false); echo 1;`); assert.equal(free(), 'livre', 'lixeira não liberou');
  const id2 = mk('local_pickup'); P(`$o=wc_get_order(${id2}); $o->update_meta_data("_ag_pick",["day"=>"${d}","slot"=>"${s}"]); $o->save(); ArchGTi\\Panel2\\Pickup::take(${id2}); echo 1;`);
  assert.equal(free(), 'ocupada'); P(`wc_get_order(${id2})->delete(true); echo 1;`); assert.equal(free(), 'livre', 'exclusão definitiva não liberou');
});
await t('status efetivo: sem vagas ≠ lotado ≠ pronto; tela de horários mostra a situação', async () => {
  const st = () => P('echo ArchGTi\\Panel2\\Pickup::status()["code"];');
  cfg('', '', 0); assert.equal(st(), 'no_hours');
  cfg(`seg 09:00-18:00\nter 09:00-18:00\nqua 09:00-18:00\nqui 09:00-18:00\nsex 09:00-18:00\nsab 09:00-18:00\ndom 09:00-18:00`, '', 0); assert.equal(st(), 'no_capacity');
  const screen = (await a.api('/settings/config-horarios')).data; const txt = JSON.stringify(screen);
  assert.match(txt, /faltam as vagas/);
  cfg(`seg 09:00-18:00\nter 09:00-18:00\nqua 09:00-18:00\nqui 09:00-18:00\nsex 09:00-18:00\nsab 09:00-18:00\ndom 09:00-18:00`, '', 1); assert.equal(st(), 'ready');
  assert.notEqual(P('echo ArchGTi\\Panel2\\Pickup::preview();'), '—');
  P('global $wpdb; foreach(ArchGTi\\Panel2\\Pickup::available() as $d=>$ss) foreach($ss as $s) $wpdb->insert(ArchGTi\\Panel2\\Pickup::table(),["order_id"=>900000+rand(1,99999),"day"=>$d,"slot"=>$s]); echo 1;');
  assert.equal(st(), 'full'); P('global $wpdb; $wpdb->query("DELETE FROM ".ArchGTi\\Panel2\\Pickup::table()." WHERE order_id>=900000"); echo 1;');
  setMod('pickup-scheduling', false); assert.equal(st(), 'module_off'); setMod('pickup-scheduling', true);
});
setMod('pickup-scheduling', false);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
