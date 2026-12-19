/* Y04: aplica de verdade, pela interface, atualizações de plugin, tema, tradução e WordPress (pacotes locais). */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { Client, env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const php = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; ' + code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '/lab/updates-setup.php'], { stdio: ['ignore', 'ignore', 'ignore'] });
php('activate_plugin("lab-atualizavel/lab-atualizavel.php");');
const steps = [];
const step = async (name, fn) => { try { await fn(); steps.push({ name, ok: true }); } catch (e) { steps.push({ name, ok: false, error: String(e.message).replace(/\u001b\[[0-9;]*m/g, '').slice(0, 500) }); } };
const admin = await new Client().login('admin');
const run = (c, action, values) => c.api(`/view/atualizacoes/actions/${action}`, 'POST', { values, confirm: true });

await step('ofertas visíveis e permissões', async () => {
  const view = (await admin.api('/view/atualizacoes')).data;
  assert.deepEqual(view.actions.map((a) => a.id).filter((i) => i.startsWith('atualizar-')).sort(), ['atualizar-plugin', 'atualizar-tema', 'atualizar-traducoes', 'atualizar-wordpress']);
  const manager = await new Client().login('gerente');
  assert.equal((await run(manager, 'atualizar-plugin', { item: 'lab-atualizavel/lab-atualizavel.php', backup: true })).status, 403);
  assert.equal((await new Client().api('/view/atualizacoes')).status, 401);
});
await step('backup obrigatório e alvo validado', async () => {
  assert.equal((await run(admin, 'atualizar-plugin', { item: 'lab-atualizavel/lab-atualizavel.php', backup: false })).status, 422);
  assert.equal((await run(admin, 'atualizar-plugin', { item: 'woocommerce/woocommerce.php', backup: true })).status, 422);
  assert.equal((await admin.api('/view/atualizacoes/actions/atualizar-plugin', 'POST', { values: { item: 'lab-atualizavel/lab-atualizavel.php', backup: true } })).status, 428);
});

const browser = await chromium.launch(); const page = await browser.newPage({ viewport: { width: 1366, height: 900 } }); page.setDefaultTimeout(120000);
await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/);
const apply = async (label, backup = true) => {
  await page.goto(URL_ + '/dashboard/atualizacoes'); await page.getByRole('button', { name: label, exact: true }).click();
  const dialog = page.getByRole('dialog', { name: label });
  if (backup) await dialog.locator('[data-field=backup] input').check();
  await dialog.getByRole('button', { name: 'Confirmar' }).click();
  await page.locator('[role=status], [role=alert]').filter({ hasText: /Conclu|não foi/i }).first().waitFor();
  const text = await page.locator('[role=status], [role=alert]').allInnerTexts(); assert(!/não foi/.test(text.join()), text.join());
  await page.getByRole('button', { name: label, exact: true }).waitFor({ state: 'detached' });
};
await step('atualizar plugin e manter ativo', async () => { await apply('Atualizar plugin'); assert.equal(php('echo get_plugin_data(WP_PLUGIN_DIR."/lab-atualizavel/lab-atualizavel.php")["Version"], (int) is_plugin_active("lab-atualizavel/lab-atualizavel.php");'), '2.01'); });
await step('atualizar tema', async () => { await apply('Atualizar tema'); assert.equal(php('echo wp_get_theme("lab-tema")->get("Version");'), '2.0'); });
await step('atualizar traduções', async () => { await apply('Atualizar traduções', false); assert.equal(php('echo (int) file_exists(WP_LANG_DIR."/plugins/lab-atualizavel-pt_BR.mo");'), '1'); });
await step('atualizar WordPress', async () => {
  const before = php('echo count(wc_get_orders(["limit"=>-1])), "/", wp_count_posts("product")->publish;');
  await apply('Atualizar WordPress');
  assert.match(php('echo $GLOBALS["wp_version"];'), /\.9$/);
  assert.equal(php('echo count(wc_get_orders(["limit"=>-1])), "/", wp_count_posts("product")->publish;'), before);
  assert.equal((await (await new Client().login('admin')).raw('/dashboard/')).status, 200);
  await page.screenshot({ path: RESULTS + '/atualizacoes-aplicadas.png', fullPage: true });
});
await step('auditoria registrada', async () => { assert.equal(php('global $wpdb; echo $wpdb->get_var("SELECT COUNT(DISTINCT action) FROM {$wpdb->prefix}archpanel2_audit WHERE action LIKE \'atualizar-%\'");'), '4'); });
await browser.close();
const ok = steps.every((s) => s.ok);
fs.writeFileSync(RESULTS + '/updates.json', JSON.stringify({ at: new Date().toISOString(), steps, results: [{ ids: ['Y04'], name: 'aplicar atualizações', ok }] }, null, 1));
console.log(steps.map((s) => (s.ok ? 'ok   ' : 'FALHOU ') + s.name + (s.error ? ' :: ' + s.error : '')).join('\n'));
process.exit(ok ? 0 : 1);
