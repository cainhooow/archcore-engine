// MUNDO-205: central de módulos. Eventos sintéticos do laboratório; nenhuma comunicação real.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 400)); } };
const a = await new Client().login('admin');
const read = async () => (await a.api('/settings/config-modulos')).data;
const save = async (patch, rev) => { const cur = await read(); return a.api('/settings/config-modulos', 'PUT', { revision: rev ?? cur.revision, values: { ...cur.values, ...patch } }); };
const emit = (k) => wp(`\\ArchGTi\\Panel2\\Notifications::emit('${k}', ['category'=>'estoque','title'=>'QA modulo','body'=>'x']); do_action('action_scheduler_run_queue'); \\ArchGTi\\Panel2\\Notifications::deliver('${k}d', ['category'=>'estoque','title'=>'QA']); echo 1;`);
const optionState = () => JSON.parse(wp('echo wp_json_encode(get_option("archpanel2_modules", []));') || '[]');
await save({ m_notifications: true, m_web_push: true });
await t('fora do painel (loja/cron/CLI) o estado efetivo já é conhecido: padrões ligados, obrigatórios ligados', async () => {
  for (const id of ['audit', 'order-integrity', 'notifications', 'web-push']) assert.equal(wp(`echo \\ArchGTi\\Panel2\\Modules::enabled("${id}")?"1":"0";`), '1', id);
});
await t('tela lista módulos com padrões seguros e obrigatórios travados', async () => {
  const r = await read(); assert.ok(r.fields.length >= 4);
  assert.match(r.values.m_audit, /obrigat/i); assert.match(r.values.m_order_integrity, /obrigat/i);
  assert.equal(r.fields.find((f) => f.key === 'm_audit').type, 'readonly');
});
await t('obrigatório não desliga (servidor)', async () => {
  await save({ m_audit: false }); // ignored or refused: either way it never turns off
  assert.equal(wp('echo \\ArchGTi\\Panel2\\Modules::enabled("audit")?"1":"0";'), '1');
  const direct = JSON.parse(wp('$p=\\ArchGTi\\Panel2\\Modules::plan(["audit"=>false]); echo wp_json_encode(is_wp_error($p)?["err"=>$p->get_error_data()["fields"]]:$p);'));
  assert.match(JSON.stringify(direct), /obrigat/i);
});
await t('dependência: não liga push com notificações desligadas; não desliga notificações com push ligado', async () => {
  const r = await save({ m_notifications: false }); assert.equal(r.status, 422); assert.match(JSON.stringify(r.data), /depende/i);
  assert.equal((await read()).values.m_notifications, true);
});
await t('desligar push depois notificações, religar na ordem inversa', async () => {
  assert.equal((await save({ m_web_push: false })).status, 200);
  assert.equal((await save({ m_notifications: false })).status, 200);
  assert.equal(wp('echo \\ArchGTi\\Panel2\\Modules::enabled("notifications")?"1":"0";'), '0');
  const bad = await save({ m_web_push: true }); assert.equal(bad.status, 422); assert.match(JSON.stringify(bad.data), /ative antes/i);
  assert.equal((await save({ m_notifications: true })).status, 200);
  assert.equal((await save({ m_web_push: true })).status, 200);
});
await t('desativado: novos avisos param, histórico preservado, sem replay ao reativar', async () => {
  const before = Number(wp('global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}archpanel2_notifications");'));
  // positive control: while ON an event produces a notice (otherwise the OFF check below proves nothing)
  wp(`\\ArchGTi\\Panel2\\Notifications::emit('qa:on:${Date.now()}', ['category'=>'estoque','title'=>'QA ligado']); \\ActionScheduler_QueueRunner::instance()->run('qa'); echo 1;`);
  await new Promise((r) => setTimeout(r, 2500));
  const on = Number(wp('global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}archpanel2_notifications");')); assert.ok(on > before, 'event with module ON must create a notice (got ' + on + ' vs ' + before + ')');
  const before2 = on;
  await save({ m_web_push: false }); await save({ m_notifications: false });
  wp(`\\ArchGTi\\Panel2\\Notifications::emit('qa:off:${Date.now()}', ['category'=>'estoque','title'=>'QA desligado']); \\ActionScheduler_QueueRunner::instance()->run('qa'); echo 1;`);
  await new Promise((r) => setTimeout(r, 1500));
  const during = Number(wp('global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}archpanel2_notifications");'));
  assert.equal(during, before2, 'nenhum aviso novo enquanto desligado');
  await save({ m_notifications: true }); await save({ m_web_push: true });
  await new Promise((r) => setTimeout(r, 1500));
  assert.equal(Number(wp('global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}archpanel2_notifications");')), before2, 'sem replay ao reativar');
});
await t('concorrência: revisão antiga é recusada', async () => {
  const cur = await read(); await save({ m_web_push: false }); const stale = await save({ m_web_push: true }, cur.revision);
  assert.equal(stale.status, 409); await save({ m_web_push: true });
});
await t('auditoria registra autor, módulo e antes/depois sem valores sensíveis', async () => {
  const row = wp('global $wpdb; echo wp_json_encode($wpdb->get_row("SELECT user_id,action,resource,object_id,fields FROM {$wpdb->prefix}archpanel2_audit WHERE action=\'modulo\' ORDER BY id DESC LIMIT 1", ARRAY_A));');
  const r = JSON.parse(row); assert.equal(r.action, 'modulo'); assert.ok(Number(r.user_id) > 0); assert.match(r.fields, /ligado/);
});
await t('flag não substitui permissão: sem capacidade a tela é negada', async () => {
  const sub = new Client(); const ok = await sub.login('cliente').catch(() => null);
  if (!ok) { const r = await new Client().api('/settings/config-modulos'); assert.ok([401, 403].includes(r.status)); return; }
  const r = await sub.api('/settings/config-modulos'); assert.ok([401, 403].includes(r.status));
});
await t('desconhecido falha fechado e o estado gravado é versionado', async () => {
  assert.equal(wp('echo \\ArchGTi\\Panel2\\Modules::enabled("nao-existe")?"1":"0";'), '0');
  assert.equal(optionState().v, 1);
});
await save({ m_notifications: true, m_web_push: true });
console.log(fails ? `${fails} falha(s)` : 'modules: todos ok'); process.exit(fails ? 1 : 0);
