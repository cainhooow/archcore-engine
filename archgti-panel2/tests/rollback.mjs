/* Q04: instalação pelo zip, convivência com o ArchPanel 1.x, desativação e reinstalação. Exige lab com AP2_PKG=1. */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, EVIDENCE, RESULTS, URL_ } from './client.mjs';
// $is_apache: a CLI não é Apache e sem isso o WordPress não grava o .htaccess.
const php = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; $GLOBALS["is_apache"] = true;  require_once ABSPATH."wp-admin/includes/plugin.php"; ' + code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
const htaccess = () => execFileSync('docker', ['exec', (process.env.LAB_NAME||'mm-ap2')+'-web', 'cat', '/var/www/html/.htaccess'], { encoding: 'utf8' });
const steps = [];
const step = async (name, fn) => { try { await fn(); steps.push({ name, ok: true }); } catch (e) { steps.push({ name, ok: false, error: String(e.message).slice(0, 300) + (e.cause ? ' | ' + String(e.cause.message || e.cause).slice(0, 200) : '') }); } };
const status = async (client, path) => (await client.raw(path));
const releaseDir = process.env.AP2_RELEASE_DIR || EVIDENCE + '/release';
const manifest = JSON.parse(fs.readFileSync(releaseDir + '/manifest.json'));
const counts = () => php('echo wp_count_posts("product")->publish, "/", count(wc_get_orders(["limit"=>-1])), "/", count_users()["total_users"];');
const admin = await new Client().login('admin');
let before;

await step('arquivos instalados iguais ao manifesto', async () => {
  for (const [file, sha] of Object.entries(manifest.files)) assert.equal(execFileSync('docker', ['exec', (process.env.LAB_NAME||'mm-ap2')+'-web', 'sha256sum', '/var/www/html/wp-content/plugins/archgti-panel2/' + file], { encoding: 'utf8' }).split(' ')[0], sha, file);
});
const sh = (cmd) => execFileSync('docker', ['exec', (process.env.LAB_NAME||'mm-ap2')+'-web', 'sh', '-c', cmd], { encoding: 'utf8' });
const swap = (zip) => { execFileSync('docker', ['cp', zip, (process.env.LAB_NAME||'mm-ap2')+'-web:/tmp/swap.zip']); sh('rm -rf wp-content/plugins/archgti-panel2 && php -r \'$z=new ZipArchive; $z->open("/tmp/swap.zip"); $z->extractTo("wp-content/plugins/");\' && chown -R www-data:www-data wp-content/plugins/archgti-panel2 && sleep 5'); }; // o opcache revalida a cada 2 s
await step('upgrade do dev.1 para o candidato preserva proteção, auditoria e dados', async () => {
  swap(EVIDENCE + '/selado-dev1/release/archgti-panel2-2.0.0-dev.1.zip');
  const old = await new Client().login('admin');
  assert.equal(old.boot.version, '2.0.0-dev.1');
  const cur = (await old.api('/settings/rotas')).data;
  assert.equal((await old.api('/settings/rotas', 'PUT', { values: { ...cur.values, protect: true }, revision: cur.revision })).status, 200);
  const audit = () => Number(php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}archpanel2_audit");'));
  const rows = audit(), data = counts();
  swap(releaseDir + '/' + manifest.package);
  const next = await new Client().login('admin');
  assert.equal(next.boot.version, manifest.version);
  assert.equal(php('echo get_option("archpanel2_routing"), (int) is_plugin_active("archgti-panel2/archgti-panel2.php");'), '11');
  assert.match(htaccess(), /dashboard\/legacy\/wp-admin/);
  assert(audit() >= rows); assert.equal(counts(), data);
  const again = (await next.api('/settings/rotas')).data;
  assert.equal((await next.api('/settings/rotas', 'PUT', { values: { ...again.values, protect: false }, revision: again.revision })).status, 200);
});
await step('painel novo e 1.x ativos ao mesmo tempo', async () => {
  php('$r=activate_plugin("archgti-panel/archgti-panel.php"); if(is_wp_error($r)) exit(1);');
  assert.equal(php('echo (int) is_plugin_active("archgti-panel/archgti-panel.php"), (int) is_plugin_active("archgti-panel2/archgti-panel2.php");'), '11');
  assert.equal((await status(admin, '/dashboard/')).status, 200);
  assert.equal((await status(admin, '/wp-admin/admin.php?page=archgti-panel')).status, 200);
  before = counts();
});
await step('proteção desligada por padrão e ligada sob demanda', async () => {
  assert.equal((await status(admin, '/wp-admin/edit.php')).status, 200);
  const cur = (await admin.api('/settings/rotas')).data;
  const r = await admin.api('/settings/rotas', 'PUT', { values: { ...cur.values, protect: true }, revision: cur.revision });
  assert.equal(r.status, 200, JSON.stringify(r.data));
  assert.match(htaccess(), /dashboard\/legacy\/wp-admin/);
  assert.equal((await status(await new Client().login('gerente'), '/wp-admin/edit.php')).status, 302);
});
await step('desativar devolve o wp-admin e retira a regra', async () => {
  php('deactivate_plugins("archgti-panel2/archgti-panel2.php");');
  assert.doesNotMatch(htaccess(), /legacy\/wp-admin/);
  assert.equal((await status(await new Client().login('gerente'), '/wp-admin/edit.php')).status, 200);
  assert.equal((await status(admin, '/wp-admin/admin.php?page=archgti-panel')).status, 200);
  assert.equal(counts(), before);
});
await step('reativar não religa a proteção', async () => {
  php('$r=activate_plugin("archgti-panel2/archgti-panel2.php"); if(is_wp_error($r)) exit(1); flush_rewrite_rules();');
  assert.equal(php('echo get_option("archpanel2_routing") ?: "0";'), '0');
  const again = await new Client().login('admin');
  assert.equal((await status(again, '/dashboard/')).status, 200);
  assert.equal(counts(), before);
});
await step('remover os arquivos não afeta loja nem 1.x', async () => {
  execFileSync('docker', ['exec', (process.env.LAB_NAME||'mm-ap2')+'-web', 'rm', '-rf', '/var/www/html/wp-content/plugins/archgti-panel2']);
  const again = await new Client().login('admin');
  assert.equal((await status(again, '/wp-admin/admin.php?page=archgti-panel')).status, 200);
  assert.equal((await status(again, '/')).status, 200);
  assert.equal(counts(), before);
});
const ok = steps.every((s) => s.ok);
fs.writeFileSync(RESULTS + '/rollback.json', JSON.stringify({ at: new Date().toISOString(), url: URL_, package: manifest.package, sha256: manifest.sha256, steps, results: [{ ids: ['Q04'], name: 'pacote instalável e rollback', ok }] }, null, 1));
console.log(steps.map((s) => (s.ok ? 'ok   ' : 'FALHOU ') + s.name + (s.error ? ' :: ' + s.error : '')).join('\n'));
process.exit(ok ? 0 : 1);
