// Web Push no laboratório: validação, cifragem real com a biblioteca e envio interceptado (nada sai para a internet).
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import { Client, URL_ } from './client.mjs';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' });
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const a = await new Client().login('admin');
const ec = crypto.createECDH('prime256v1'); ec.generateKeys();
const sub = (endpoint) => ({ endpoint, keys: { p256dh: ec.getPublicKey().toString('base64url'), auth: crypto.randomBytes(16).toString('base64url') }, label: 'QA' });
await t('chave pública disponível e privada nunca sai', async () => { const s = (await a.api('/push')).data; assert(s.supported); assert(s.publicKey.length > 80); assert(!JSON.stringify(s).includes('private')); });
await t('endereços fora dos serviços de push são recusados (SSRF)', async () => {
  for (const e of ['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.evil.test/x', 'https://evilfcm.googleapis.com/x', 'https://user@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8080/x'])
    assert.equal((await a.api('/push/subscribe', 'POST', sub(e))).status, 422, e);
});
let id;
await t('registra, lista sem segredos e guarda cifrado', async () => {
  const r = (await a.api('/push/subscribe', 'POST', sub('https://fcm.googleapis.com/fcm/send/qa-' + Date.now()))).data; id = r.devices.at(-1).id;
  assert(!JSON.stringify(r).includes('googleapis'));
  assert(!wp("echo serialize(get_user_meta(get_user_by('login','admin')->ID,'archpanel2_push',true));").includes('googleapis'));
});
const run = (code) => wp(`add_filter('pre_http_request', function($p,$a,$u){ echo json_encode(['len'=>strlen($a['body']),'enc'=>$a['headers']['Content-Encoding'],'auth'=>substr($a['headers']['Authorization'],0,8),'redir'=>$a['redirection']]),PHP_EOL; return ['response'=>['code'=>CODE],'body'=>'','headers'=>[],'cookies'=>[]]; },PHP_INT_MAX,3); $u=get_user_by('login','admin')->ID; \\ArchGTi\\Panel2\\Notifications::deliver('push'.microtime(true), ['category'=>'pedidos','title'=>'Novo pedido','body'=>'R$ 10,00']); global $wpdb; $n=$wpdb->get_var("SELECT MAX(id) FROM ".\\ArchGTi\\Panel2\\Notifications::table()." WHERE user_id=$u"); \\ArchGTi\\Panel2\\Push::deliver($u,(int)$n,1); echo count((array)get_user_meta($u,'archpanel2_push',true) ?: []);`.replace('CODE', code));
await t('envio cifrado aes128gcm com VAPID e sem seguir redirecionamento', async () => { const out = run(201); const line = JSON.parse(out.split('\n').find((l) => l.startsWith('{'))); assert.equal(line.enc, 'aes128gcm'); assert(line.len > 500); assert.match(line.auth, /^(vapid|WebPush)/); assert.equal(line.redir, 0); });
await t('assinatura expirada (410) é removida', async () => { const before = (await a.api('/push')).data.devices.length; const o = run(410); const after = (await a.api('/push')).data.devices; assert(after.length < before, before + ' -> ' + JSON.stringify(after) + ' | ' + o); });
await t('worker e manifest ficam dentro do painel e o worker não intercepta', async () => {
  const sw = await a.raw(URL_ + '/dashboard/sw.js'); const body = await sw.text(); assert.equal(sw.status, 200); assert.match(sw.headers.get('content-type'), /javascript/); assert(!/addEventListener\('fetch'|caches\./.test(body));
  const m = await (await a.raw(URL_ + '/dashboard/manifest.webmanifest')).json(); assert.equal(m.scope, '/dashboard/');
});
await a.api('/push/revoke', 'POST', { id });
process.exit(fails ? 1 : 0);
