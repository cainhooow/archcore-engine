/* Compatibilidade com Elementor: conteúdo preservado no painel e editor nativo aberto pelo caminho legado. */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { Client, env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const php = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; ' + code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
php('$r=activate_plugin("elementor/elementor.php"); if(is_wp_error($r)) exit(1); update_option("elementor_onboarded", 1);');
const id = php('echo wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_title"=>"Vitrine Elementor","post_content"=>"<p>marcador original</p>","meta_input"=>["_elementor_edit_mode"=>"builder","_elementor_data"=>"[]"]]);');
const steps = [];
const step = async (name, fn) => { try { await fn(); steps.push({ name, ok: true }); } catch (e) { steps.push({ name, ok: false, error: String(e.message).slice(0, 500) }); } };
const admin = await new Client().login('admin');
await step('conteúdo do Elementor não é reescrito pelo painel', async () => {
  const r = (await admin.api('/r/paginas/' + id)).data;
  assert.equal(r.fields.find((f) => f.key === 'content').type, 'readonly');
  await admin.api('/r/paginas/' + id, 'PUT', { values: { title: 'Vitrine Elementor 2', content: 'sobrescrito' }, revision: r.revision });
  assert.equal(php(`echo get_post(${id})->post_content;`), '<p>marcador original</p>');
  assert(r.links.some((l) => l.legacy === `post.php?post=${id}&action=elementor`));
});
const browser = await chromium.launch(); const page = await browser.newPage({ viewport: { width: 1366, height: 900 } }); page.setDefaultTimeout(60000);
const errors = [];
const failed = [];
page.on('response', (r) => { if (r.status() >= 400) failed.push(r.status() + ' ' + new URL(r.url()).pathname); });
page.on('pageerror', (e) => errors.push(e.message));
await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/);
const go = (p) => page.goto(URL_ + '/dashboard/' + p);
await step('editor abre sob /dashboard/legacy/wp-admin/ com a proteção ligada', async () => {
  await go('rotas'); await page.locator('[data-field=protect] input').check(); await page.locator('main button[type=submit]').click(); await page.locator('[role=status]').first().waitFor();
  await go('paginas/' + id);
  await page.getByRole('button', { name: /Abrir no Elementor/ }).click();
  await page.waitForURL(/dashboard\/legacy\/wp-admin\/post\.php/);
  try {
    await page.locator('#elementor-loading').waitFor({ state: 'hidden', timeout: 60000 });
    await page.locator('#elementor-panel, [id^=elementor-panel], #elementor-editor-wrapper-v2, .elementor-panel').first().waitFor();
  } finally { await page.screenshot({ path: RESULTS + '/elementor-legado.png' }); }
});
await step('proteção desligada ao final', async () => {
  await go('rotas'); await page.locator('[data-field=protect] input').uncheck(); await page.locator('main button[type=submit]').click(); await page.locator('[role=status]').first().waitFor();
});
await browser.close();
const ok = steps.every((s) => s.ok);
fs.writeFileSync(RESULTS + '/compat.json', JSON.stringify({ at: new Date().toISOString(), elementor: php('echo get_plugin_data(WP_PLUGIN_DIR."/elementor/elementor.php")["Version"];'), steps, editorErrors: errors.slice(0, 5), failedRequests: failed.slice(0, 15), results: [{ ids: ['T06'], name: 'compatibilidade Elementor', ok }] }, null, 1));
console.log(steps.map((s) => (s.ok ? 'ok   ' : 'FALHOU ') + s.name + (s.error ? ' :: ' + s.error : '')).join('\n'));
if (!ok) console.log(errors.slice(0, 4), failed.slice(0, 10));
process.exit(ok ? 0 : 1);
