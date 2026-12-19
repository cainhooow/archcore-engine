import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, RESULTS, URL_ } from './client.mjs';

const results = [];
async function t(ids, name, fn) {
  try { await fn(); results.push({ ids: ids.split(' '), name, ok: true }); }
  catch (e) { results.push({ ids: ids.split(' '), name, ok: false, error: String(e.message).slice(0, 500) }); }
}
const docker = (cmd) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'sh', '-c', cmd]).toString();
const admin = await new Client().login('admin');
const loc = async (c, url, options) => { const r = await c.raw(url, options); return { status: r.status, to: (r.headers.get('location') || '').replace(URL_, ''), text: r.status === 200 ? await r.text() : '' }; };
const rotas = async (values) => { const cur = (await admin.api('/settings/rotas')).data; return admin.api('/settings/rotas', 'PUT', { values, revision: cur.revision }); };

await t('R05', 'administrador provisiona alias sem mudar proteção', async () => {
 const before = docker('php -r \'require "/var/www/html/wp-load.php"; echo get_option("archpanel2_routing");\'');
 docker('php -r \'$p="/var/www/html/.htaccess"; $lines=file($p); file_put_contents($p,implode("",array_filter($lines,static fn($line)=>!str_contains($line,"dashboard/legacy/wp-admin/"))));\'');
 const r = await admin.api('/legacy/open','POST',{path:'index.php'}); assert.equal(r.status,200,JSON.stringify(r.data));
 assert.equal((await loc(admin,r.data.url)).status,200);
 assert.match(docker('cat /var/www/html/.htaccess'),/dashboard\/legacy\/wp-admin/);
 assert.equal(docker('php -r \'require "/var/www/html/wp-load.php"; echo get_option("archpanel2_routing");\''),before);
});
await t('P01', 'editores visuais redirecionam no servidor, sem baixar a SPA (rc.41)', async () => {
  const r = await admin.raw('/dashboard/automacoes'); assert.equal(r.status, 302); assert.match(r.headers.get('location') || '', /\/dashboard\/estudio\/automacoes$/);
  const item = await admin.raw('/dashboard/automacoes/7'); assert.equal(item.status, 302); assert.match(item.headers.get('location') || '', /\/dashboard\/estudio\/automacoes\?id=7$/);
  assert.equal((await admin.raw('/dashboard/produtos')).status, 200);
});
await t('P02', 'o documento traz o esquema do usuário e coincide com a rota /schema', async () => {
  const html = await (await admin.raw('/dashboard/produtos')).text();
  const boot = JSON.parse(/<script type="application\/json" id="archpanel-boot">(.*?)<\/script>/s.exec(html)[1]);
  const rest = (await admin.api('/schema')).data;
  assert.deepEqual(boot.schema, rest);
});
await t('R01', 'base configurável e deep link', async () => {
  assert.equal((await loc(admin, '/dashboard/produtos/1')).status, 200);
  assert.equal((await loc(admin, '/dashboard')).to, '/dashboard/');
  assert.equal((await rotas({ base: 'painel' })).status, 200);
  assert.equal((await loc(admin, '/painel/pedidos')).status, 200);
  assert.equal((await rotas({ base: 'wp-admin' })).status, 422);
  const cur = (await admin.api('/settings/rotas')).data;
  assert.equal((await admin.api('/settings/rotas', 'PUT', { values: { base: 'dashboard' }, revision: cur.revision })).status, 200);
});
await t('R05', 'antes da proteção o wp-admin segue aberto', async () => { assert.equal((await loc(admin, '/wp-admin/index.php')).status, 200); });
await t('R05', 'alias funciona antes da proteção e exige autorização', async () => {
 const c = await new Client().login('admin');
 assert.equal((await c.api('/legacy/open', 'POST', {path:'index.php'})).data.url, URL_ + '/dashboard/legacy/wp-admin/index.php');
 assert.equal((await loc(c, '/dashboard/legacy/wp-admin/index.php')).status, 200);
 const other = await new Client().login('gestor');
 assert.equal((await loc(other, '/dashboard/legacy/wp-admin/index.php')).status, 302);
 assert.equal((await loc(other, '/dashboard/legacy/wp-admin/profile.php')).status, 302);
 assert.equal((await c.api('/legacy/open', 'POST', {path:'plugin-editor.php'})).status, 403);
});
await t('R04', 'ligar proteção', async () => { const r = await rotas({ protect: true }); assert.equal(r.status, 200, JSON.stringify(r.data)); assert.match(docker('cat /var/www/html/.htaccess'), /dashboard\/legacy\/wp-admin/); });
await t('R04', 'redireciona só a navegação direta', async () => {
  const anon = new Client();
  assert.match((await loc(anon, '/wp-admin/')).to, /^\/dashboard\/login\//);
  const fresh = await new Client().login('admin');
  assert.equal((await loc(fresh, '/wp-admin/')).to, '/dashboard/');
  assert.equal((await loc(fresh, '/wp-admin/plugins.php')).to, '/dashboard/');
  assert.equal((await loc(fresh, '/wp-admin/options-general.php', { method: 'POST' })).to, '/dashboard/');
  assert.equal((await loc(fresh, '/wp-admin//plugins.php')).to, '/dashboard/');
  // Caminho cru com barra dupla na frente: não pode ser lido como domínio.
  const raw = execFileSync('docker', ['exec', (process.env.LAB_NAME||'mm-ap2')+'-web', 'curl', '-s', '-o', '/dev/null', '-w', '%{http_code} %{redirect_url}', '--path-as-is', 'http://localhost//wp-admin/plugins.php']).toString();
  assert.match(raw, /^30[12] .*(dashboard\/login|dashboard\/)/);
  assert.equal((await loc(anon, '/wp-admin/admin-ajax.php')).status, 400);
  assert.equal((await loc(anon, '/wp-admin/admin-post.php')).status, 200);
  assert.equal((await loc(anon, '/wp-cron.php')).status, 200);
  assert.equal((await loc(anon, '/wp-json/')).status, 200);
  assert.equal((await loc(anon, '/wp-login.php')).status, 200);
  assert.equal((await loc(fresh, '/wp-admin/profile.php')).status, 200);
  assert.equal((await loc(anon, '/wp-admin/css/login.min.css')).status, 200);
});
await t('R02', 'login nativo completo e retorno seguro', async () => {
  const anon = new Client();
  const login = await loc(anon, '/dashboard/login/');
  assert.equal(login.status, 302); assert.match(login.to, /^\/wp-login\.php\?/);
  assert.equal(new URL(login.to, URL_).searchParams.get('redirect_to'), URL_ + '/dashboard/');
  const native = await loc(anon, login.to); assert.match(native.text, /id="loginform"/);
  const deep = await loc(anon, '/dashboard/produtos');
  assert.match(deep.to, /login\/\?redirect=/);
  const redirect = await loc(anon, deep.to);
  assert.equal(new URL(redirect.to, URL_).searchParams.get('redirect_to'), URL_ + '/dashboard/produtos');
  const evil = await loc(anon, '/dashboard/login/?redirect=' + encodeURIComponent('https://exemplo.invalid/'));
  assert(!evil.to.includes('exemplo.invalid'));
  const wrong = await new Client().login('admin', 'senha-errada'); assert.equal(wrong.boot, null);
});
await t('R03 F03', 'logout e recuperação', async () => {
  const c = await new Client().login('admin');
  const link = '/wp-login.php?action=lostpassword';
  const lost = await loc(new Client(), link); assert([200, 302].includes(lost.status), link + ' ' + lost.status);
  const out = c.boot.logout.replace(URL_, '');
  const done = await loc(c, out);
  assert.equal(done.status, 302); assert.match(done.to, /dashboard\/login/);
  assert.equal((await c.api('/schema')).status !== 200, true);
  assert.match((await loc(c, '/dashboard/')).to, /login/);
});
await t('R05', 'legado só para autorizados', async () => {
  const gestor = await new Client().login('gestor'); // administrador sem autorização nominal
  assert.equal((await gestor.api('/legacy/open', 'POST', { path: 'index.php' })).status, 403);
  assert.equal((await loc(gestor, '/dashboard/legacy/wp-admin/index.php')).status, 302);
  const manager = await new Client().login('gerente');
  assert.equal((await manager.api('/legacy/open', 'POST', {})).status, 403);
  assert.equal((await loc(manager, '/wp-admin/edit.php?post_type=product')).to, '/dashboard/');
  const c = await new Client().login('admin');
  assert.equal((await loc(c, '/dashboard/legacy/wp-admin/index.php')).status, 302, 'sem concessão');
  const open = await c.api('/legacy/open', 'POST', { path: 'plugins.php' });
  assert.equal(open.status, 200);
  for (const page of ['plugins.php', 'index.php', '', 'edit.php?post_type=product', 'options-general.php', 'post-new.php?post_type=page']) {
    const r = await loc(c, '/dashboard/legacy/wp-admin/' + page);
    assert.equal(r.status, 200, page + ' ' + r.status + ' ' + r.to);
  }
  // link absoluto vindo do legado continua no legado
  assert.equal((await loc(c, '/wp-admin/themes.php', { headers: { referer: URL_ + '/dashboard/legacy/wp-admin/index.php' } })).to, '/dashboard/legacy/wp-admin/themes.php');
  // concessão não vale para outra pessoa
  const grant = [...c.jar.values()].find((x) => x.name === 'archpanel2_grant');
  const thief = await new Client().login('gestor'); thief.jar.set('g', grant);
  assert.equal((await loc(thief, '/dashboard/legacy/wp-admin/index.php')).status, 302);
});
await t('R05', 'salvar no legado funciona', async () => {
  const c = await new Client().login('admin'); await c.api('/legacy/open', 'POST', {});
  const html = (await loc(c, '/dashboard/legacy/wp-admin/options-general.php')).text;
  const form = Object.fromEntries([...html.matchAll(/<input type=['"]hidden['"][^>]*name=['"]([^'"]+)['"][^>]*value=['"]([^'"]*)['"]/g)].map((m) => [m[1], m[2]]));
  assert(form._wpnonce, 'nonce');
  const r = await loc(c, '/dashboard/legacy/wp-admin/options.php', { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded', referer: URL_ + '/dashboard/legacy/wp-admin/options-general.php' }, body: new URLSearchParams({ option_page: 'general', action: 'update', _wpnonce: form._wpnonce, _wp_http_referer: '/dashboard/legacy/wp-admin/options-general.php', blogname: 'Salvo pelo legado' }) });
  assert.equal(r.status, 302); assert.match(r.to, /legacy\/wp-admin/);
});
await t('R06', 'voltar ao ArchPanel', async () => { const c = await new Client().login('admin'); await c.api('/legacy/open', 'POST', {}); assert.match((await loc(c, '/dashboard/legacy/wp-admin/index.php')).text, /Voltar ao ArchPanel/); });
await t('R07', 'recuperação de emergência', async () => {
  const c = await new Client().login('admin');
  docker('touch /var/www/html/wp-content/archpanel2-recovery');
  try { assert.equal((await loc(c, '/wp-admin/index.php')).status, 200); }
  finally { docker('rm /var/www/html/wp-content/archpanel2-recovery'); }
  assert.equal((await loc(c, '/wp-admin/index.php')).to, '/dashboard/');
  docker(`php -r 'require "/var/www/html/wp-load.php"; delete_option("archpanel2_routing");'`);
  assert.equal((await loc(c, '/wp-admin/index.php')).status, 200);
});
fs.writeFileSync(RESULTS + '/routing.json', JSON.stringify({ at: new Date().toISOString(), results }, null, 1));
const failed = results.filter((r) => !r.ok);
console.log(`${results.length - failed.length}/${results.length} aprovados`);
for (const f of failed) console.log('FALHOU', f.ids.join(','), f.name, '::', f.error.replace(/\s+/g, ' ').slice(0, 260));
