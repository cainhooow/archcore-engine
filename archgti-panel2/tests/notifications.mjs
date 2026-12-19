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
await t('sem sessão não há avisos', async () => { assert.equal((await new Client().api('/notifications')).status, 401); });
process.exit(fails ? 1 : 0);
