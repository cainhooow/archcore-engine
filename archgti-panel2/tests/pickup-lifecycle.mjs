// MUNDO-235/174/209/210/218/216: ciclo pagamento × vaga, conjuntos completos de pedidos e horários sem perda. Pedidos sintéticos; sem e-mail real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
const wp = (code, mem = '128M') => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-d', 'memory_limit=' + mem, '-r', 'require "/var/www/html/wp-load.php"; wp_set_current_user(1); ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const P = 'ArchGTi\\Panel2\\Pickup';
const iso = (d) => d.toISOString().slice(0, 10);
let mon = new Date(Date.now() + 4 * 864e5); while (mon.getUTCDay() !== 1) mon = new Date(mon.getTime() + 864e5);
const M = iso(mon);
wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; foreach(["tracking","own-delivery","agenda","pickup-scheduling"] as $m) $o["state"][$m]=["on"=>true]; update_option("archpanel2_modules",$o);
 update_option("ap2_hours_weekly","seg 09:00-11:00"); update_option("ap2_hours_exceptions",""); update_option("ap2_pickup_capacity",1); update_option("ap2_pickup_capacity_dates",""); update_option("ap2_pickup_lead_hours",1); update_option("ap2_pickup_days_ahead",14); update_option("woocommerce_hold_stock_minutes",60);`);
const wipe = () => wp(`global $wpdb; $wpdb->query("DELETE FROM ".${P}::table());`);
const mk = (status = 'pending', method = 'local_pickup') => Number(wp(`$o=wc_create_order(); $i=new WC_Order_Item_Shipping(); $i->set_method_id("${method}"); $o->add_item($i); $o->set_status("${status}"); $o->save(); echo $o->get_id();`));
const book = (id, slot = '09:00') => wp(`$o=wc_get_order(${id}); $b=$o->get_meta("_ag_pick"); $o->update_meta_data("_ag_pick",["day"=>"${M}","slot"=>"${slot}","at"=>time(),"releases"=>(int)($b["releases"]??0)]); $o->save(); ${P}::take(${id});`);
const status = (id, s) => wp(`wc_get_order(${id})->update_status("${s}");`);
const used = (slot = '09:00') => Number(wp(`echo ${P}::used("${M}","${slot}");`));
const info = (id) => JSON.parse(wp(`$o=wc_get_order(${id}); $v=ArchGTi\\Panel2\\Tracking::view($o,false); echo json_encode(["b"=>${P}::booking($o)!==null,"status"=>$v["status"],"sched"=>count(array_filter($v["events"],fn($e)=>$e["label"]==="Retirada agendada")),"events"=>count($v["events"])]);`));

wipe();
const a = mk();
await t('pendente segura vaga provisória com prazo', () => { book(a); assert.equal(used(), 1); assert.equal(wp(`global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".${P}::table()." WHERE order_id=${a} AND expires_at IS NOT NULL");`), '1'); });
await t('falha libera, invalida o agendamento, preserva o histórico e não promete retirada', () => { status(a, 'failed'); const i = info(a); assert.equal(used(), 0); assert.equal(i.b, false); assert.equal(i.status, 'Pagamento não aprovado'); assert.equal(i.sched, 1); });
await t('webhook repetido não acumula nada', () => { const n = info(a).events; status(a, 'failed'); wp(`do_action("woocommerce_order_status_failed",${a});`); assert.equal(info(a).events, n); assert.equal(used(), 0); });
await t('nova tentativa em pedido já falho: vaga só provisória e curta (causa do #11465)', () => {
  book(a); assert.equal(used(), 1);
  const secs = Number(wp(`global $wpdb; echo strtotime($wpdb->get_var("SELECT expires_at FROM ".${P}::table()." WHERE order_id=${a}")." UTC")-time();`)); assert.ok(secs > 0 && secs <= 900, String(secs));
  wp(`global $wpdb; $wpdb->update(${P}::table(),["expires_at"=>gmdate("Y-m-d H:i:s",time()-60)],["order_id"=>${a}]);`); // segunda recusa sem mudança de status: o prazo vence
  assert.equal(used(), 0); assert.equal(wp(`echo ${P}::valid("${M}","09:00")?1:0;`), '1');
});
await t('aprovação tardia reconquista a vaga e volta o agendamento, sem duplicar evento', () => { status(a, 'processing'); const i = info(a); assert.equal(used(), 1); assert.equal(i.b, true); assert.equal(i.sched, 2); status(a, 'processing'); assert.equal(info(a).sched, 2); });
await t('cancelamento e reembolso liberam', () => { status(a, 'cancelled'); assert.equal(used(), 0); wipe(); const b = mk(); book(b); status(b, 'processing'); status(b, 'refunded'); assert.equal(used(), 0); assert.equal(info(b).status, 'Reembolsado'); });
await t('aprovação tardia com a vaga já tomada não vende além da capacidade', () => {
  wipe(); const c = mk(); book(c); status(c, 'failed'); const d = mk(); book(d); status(d, 'processing'); status(c, 'processing');
  assert.equal(used(), 1); assert.equal(info(c).b, false); assert.equal(info(d).b, true);
});
await t('pagamento na retirada (on-hold) segura sem prazo', () => { wipe(); const e = mk(); book(e); status(e, 'on-hold'); assert.equal(wp(`global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM ".${P}::table()." WHERE expires_at IS NULL");`), '1'); });
await t('equipe não reserva vaga para pagamento recusado', () => { const f = mk('failed'); assert.equal(wp(`$r=${P}::move(wc_get_order(${f}),"${M}","10:00",1); echo is_wp_error($r)?"erro":"ok";`), 'erro'); });
await t('falha de gravação não vira agendamento (MUNDO-174)', () => {
  wipe(); const g = mk('processing');
  assert.equal(wp(`add_filter("query",fn($q)=>str_starts_with($q,"REPLACE")?"SELECT * FROM tabela_que_nao_existe":$q); global $wpdb; $wpdb->suppress_errors(true); $r=${P}::reserve(${g},"${M}","09:00"); echo is_wp_error($r)?$r->get_error_code():"ok";`), 'store');
  assert.equal(used(), 0);
});
await t('duas reservas simultâneas na última vaga: só uma', async () => {
  wipe(); const ids = [mk('processing'), mk('processing'), mk('processing'), mk('processing')];
  const { execFile } = await import('node:child_process');
  const out = await Promise.all(ids.map((id) => new Promise((ok) => execFile('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-r', `require "/var/www/html/wp-load.php"; $r=${P}::reserve(${id},"${M}","09:00"); echo is_wp_error($r)?$r->get_error_code():"ok";`], (e, s) => ok(String(s).trim())))));
  assert.equal(out.filter((x) => x === 'ok').length, 1, out.join()); assert.equal(used(), 1);
});
await t('mais de 500 pedidos novos não escondem entrega, retirada antiga nem devolução aberta (MUNDO-209/210/218)', () => {
  wipe();
  const before = Number(wp(`echo ArchGTi\\Panel2\\Incidents::dayUsed("${M}");`));
  const [own, pick, ret] = JSON.parse(wp(`$mk=function($m,$age){$o=wc_create_order(); $i=new WC_Order_Item_Shipping(); $i->set_method_id($m); $o->add_item($i); $o->set_date_created(time()-$age*DAY_IN_SECONDS); $o->set_status("processing"); $o->save(); return $o;};
   $own=$mk("motorista",90); $own->update_meta_data("_ag_deliv_date","${M}"); $own->save();
   $pick=$mk("local_pickup",90); $pick->update_meta_data("_ag_pick",["day"=>"${M}","slot"=>"09:00"]); $pick->set_status("completed"); $pick->save();
   $ret=$mk("motorista",80); $ret->update_meta_data(ArchGTi\\Panel2\\Returns::META,[["id"=>1,"status"=>"received"]]); $ret->save();
   for($n=0;$n<520;$n++){ $mk("flat_rate",1); }
   echo json_encode([$own->get_id(),$pick->get_id(),$ret->get_id()]);`, '1024M'));
  const r = JSON.parse(wp(`ArchGTi\\Panel2\\Registry::load(); $ev=array_column(ap2_ag_events(),"key");
   echo json_encode(["own"=>in_array("d-${own}",$ev),"pick"=>in_array("p-${pick}",$ev),"dup"=>count($ev)-count(array_unique($ev)),"day"=>ArchGTi\\Panel2\\Incidents::dayUsed("${M}"),"ret"=>in_array(${ret},array_map(fn($o)=>$o->get_id(),ap2_ret_orders())),"list"=>in_array(${own},array_map(fn($o)=>$o->get_id(),ap2_deliv_orders()))]);`));
  assert.deepEqual(r, { own: true, pick: true, dup: 0, day: before + 1, ret: true, list: true });
});
await t('salvar sem mudar preserva todas as pausas e exceções; data impossível é recusada sem gravar (MUNDO-216/172)', () => {
  const r = JSON.parse(wp(`ArchGTi\\Panel2\\Registry::load();
   $w="seg 09:00-11:00,12:00-14:00,16:00-18:00\\nter 08:15-09:00,10:00-11:00,12:00-13:00,14:00-15:00"; $e="2026-12-21 especial 09:00-11:00,14:00-16:00 Curto\\n2026-12-24 feriado 09:00-13:00 Vespera";
   update_option("ap2_hours_weekly",$w); update_option("ap2_hours_exceptions",$e); update_option("ap2_pickup_capacity_dates","2026-12-30 3");
   $slots=fn()=>[${P}::parseWeekly(get_option("ap2_hours_weekly")),array_map(fn($x)=>$x["iv"],${P}::parseExceptions(get_option("ap2_hours_exceptions")))];
   $before=$slots(); $def=ArchGTi\\Panel2\\Registry::get("config-horarios"); $d=$def["load"](); $ok=$def["save"]($d); $same=$slots()==$before;
   $d["exceptions"][]=["date"=>"2026-02-30","kind"=>"closed"]; $bad=$def["save"]($d);
   echo json_encode([$ok===true,$same,is_wp_error($bad),$slots()==$before,get_option("ap2_pickup_capacity_dates")]);`));
  assert.deepEqual(r, [true, true, true, true, '2026-12-30 3']);
});
await t('janela de 7 dias: hoje e hoje+6 entram, hoje+7 e cancelada não; denominador 7×capacidade (MUNDO-209)', () => {
  const r = JSON.parse(wp(`ArchGTi\\Panel2\\Registry::load(); update_option(ArchGTi\\Panel2\\Incidents::OPT_DCAP,2);
   $n=function(){ foreach(ap2_log_capacity() as $x) if(str_starts_with($x[0],"Entrega")) return $x[1]; };
   preg_match("/^(\\d+) entrega\\(s\\) para (\\d+)/",$n(),$a); $today=new DateTimeImmutable("today",wp_timezone());
   foreach([[0,"processing"],[6,"processing"],[7,"processing"],[3,"cancelled"]] as [$d,$st]){$o=wc_create_order(); $i=new WC_Order_Item_Shipping(); $i->set_method_id("motorista"); $o->add_item($i); $o->update_meta_data("_ag_deliv_date",$today->modify("+$d day")->format("Y-m-d")); $o->set_status($st); $o->save();}
   preg_match("/^(\\d+) entrega\\(s\\) para (\\d+)/",$n(),$b); echo json_encode([$b[1]-$a[1],(int)$b[2]]);`));
  assert.deepEqual(r, [2, 14]);
});
process.exit(fails ? 1 : 0);
