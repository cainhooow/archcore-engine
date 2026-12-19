// Avisos com eventos sintéticos do laboratório: nenhum pagamento nem comunicação é gerado.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' });
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 400)); } };
const a = await new Client().login('admin');
const base = { in_app: true, muted: [], min_priority: 1, quiet: false, quiet_from: '22:00', quiet_to: '07:00', low_stock: 2, summary: 'diario' };
await a.api('/notifications/preferences', 'POST', base);
const list = async (q = '') => (await a.api('/notifications' + q)).data;
const key = 'qa:' + Date.now();
const emit = (k, extra) => wp(`\\ArchGTi\\Panel2\\Notifications::deliver('${k}', ${extra});`);
await t('mesmo evento não duplica e conta como não lido', async () => {
  const before = (await list()).unread;
  const ev = "['category'=>'pedidos','title'=>'Aviso QA','link'=>'pedidos']";
  emit(key, ev); emit(key, ev);
  assert.equal((await list()).unread, before + 1);
});
await t('marcar uma, desmarcar e marcar todas', async () => {
  const n = (await list()).items.find((x) => x.title === 'Aviso QA'); const u = (await list()).unread;
  await a.api('/notifications/read', 'POST', { id: n.id }); assert.equal((await list()).unread, u - 1);
  await a.api('/notifications/read', 'POST', { id: n.id, read: false }); assert.equal((await list()).unread, u);
  await a.api('/notifications/read', 'POST', { all: true }); assert.equal((await list()).unread, 0);
});
await t('categoria silenciada e limite de estoque são respeitados', async () => {
  await a.api('/notifications/preferences', 'POST', { ...base, muted: ['clientes'], low_stock: 2 });
  emit(key + 'c', "['category'=>'clientes','title'=>'x']"); emit(key + 's', "['category'=>'estoque','title'=>'x','stock'=>5]"); emit(key + 's1', "['category'=>'estoque','title'=>'baixo','stock'=>1]");
  const u = await list('?unread=1'); assert.equal(u.unread, 1); assert.equal(u.items[0].title, 'baixo');
  await a.api('/notifications/preferences', 'POST', base);
});
await t('preferência inválida é recusada', async () => { assert.equal((await a.api('/notifications/preferences', 'POST', { ...base, quiet_from: '25:00' })).status, 422); });
await t('silêncio atravessa a meia-noite', async () => {
  const out = wp(`$u=get_user_by('login','admin')->ID; update_user_meta($u,'archpanel2_notify',['quiet'=>true,'quiet_from'=>'22:00','quiet_to'=>'07:00']); foreach(['23:30','06:59','07:00','12:00'] as $h) echo (int)\\ArchGTi\\Panel2\\Notifications::quiet($u,$h);`);
  assert.equal(out.trim(), '1100'); await a.api('/notifications/preferences', 'POST', base);
});
await t('pedido criado avisa pedido, nunca pagamento; texto sem dados do cliente', async () => {
  const id = wp("$o=wc_create_order(); $o->set_billing_first_name('Fulano'); $o->set_billing_email('fulano@example.test'); $o->save(); echo $o->get_id();").trim().split('\n').pop();
  wp('ActionScheduler::runner()->run();');
  const mine = (await list()).items.filter((x) => x.link === 'pedidos/' + id);
  assert(mine.length >= 1, 'sem aviso'); assert(mine.every((x) => x.category !== 'pagamentos')); assert(!JSON.stringify(mine).includes('ulano'));
  wp(`wc_get_order(${id})->delete(true);`);
});
await t('campanha concluída/pausada e reclamação viram avisos sem dados de contato', async () => {
  const n = Date.now();
  wp(`do_action('agme_campaign_status', 987${n % 1000}, 'sending', 'x'); do_action('agme_campaign_status', 987${n % 1000}, 'done', 'Campanha QA ${n}'); do_action('agme_campaign_status', 987${n % 1000}, 'paused', 'Campanha QA ${n}'); do_action('agme_suppressed_email', 'quem@exemplo.com', 'complaint'); do_action('agme_suppressed_email', 'outro@exemplo.com', 'bounce'); do_action('action_scheduler_run_queue');`);
  const items = (await list('?category=marketing')).items.filter((x) => x.title !== undefined);
  const titles = items.map((x) => x.title);
  assert(titles.includes('Campanha concluída') && titles.includes('Campanha pausada'), titles.join('|'));
  assert(titles.includes('Reclamação de e-mail recebida'), titles.join('|'));
  assert(!JSON.stringify(items).includes('exemplo.com'), 'e-mail vazou');
  assert(!titles.includes('Enviando'), 'estado intermediário não avisa');
});
await t('retenção: tela salva de 7 a 365 dias, recusa fora da faixa e a limpeza respeita o prazo', async () => {
  const r = await a.api('/settings/config-historico-avisos'); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 200));
  const set = (days) => a.api('/settings/config-historico-avisos', 'PUT', { revision: r.data.revision, values: { days } });
  assert.equal((await set('3')).status, 422); assert.equal((await set('400')).status, 422);
  const ok = await set('30'); assert.equal(ok.status, 200, JSON.stringify(ok.data).slice(0, 200)); assert.equal(wp('echo get_option("archpanel2_notify_retention");'), '30');
  wp(`global $wpdb; $t=\\ArchGTi\\Panel2\\Notifications::table(); $wpdb->insert($t,['user_id'=>1,'event_key'=>'qa-old-${key}','category'=>'sistema','priority'=>1,'title'=>'velho','created_at'=>gmdate('Y-m-d H:i:s',time()-40*DAY_IN_SECONDS)]); $wpdb->insert($t,['user_id'=>1,'event_key'=>'qa-new-${key}','category'=>'sistema','priority'=>1,'title'=>'novo','created_at'=>gmdate('Y-m-d H:i:s',time()-5*DAY_IN_SECONDS)]); \\ArchGTi\\Panel2\\Notifications::purge();`);
  const left = wp(`global $wpdb; echo $wpdb->get_var("SELECT GROUP_CONCAT(event_key) FROM ".\\ArchGTi\\Panel2\\Notifications::table()." WHERE event_key LIKE 'qa-%${key}'");`);
  assert(left.includes('qa-new-') && !left.includes('qa-old-'), left);
  const back = await a.api('/settings/config-historico-avisos'); await a.api('/settings/config-historico-avisos', 'PUT', { revision: back.data.revision, values: { days: '90' } });
  wp(`global $wpdb; $wpdb->query("DELETE FROM ".\\ArchGTi\\Panel2\\Notifications::table()." WHERE event_key LIKE 'qa-%${key}'");`);
});
await t('sem sessão não há avisos', async () => { assert.equal((await new Client().api('/notifications')).status, 401); });
process.exit(fails ? 1 : 0);
