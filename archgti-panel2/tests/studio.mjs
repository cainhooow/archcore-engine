/* Editores originais do Marketing Engine hospedados no ArchPanel: visualização, edição, gravação, mídia e fluxo. */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { Client, env, EVIDENCE, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const SHOTS = EVIDENCE + '/screenshots/estudio'; fs.mkdirSync(SHOTS, { recursive: true });
const browser = await chromium.launch(); const page = await browser.newPage({ viewport: { width: 1440, height: 900 } }); page.setDefaultTimeout(15000);
const errors = []; const urls = [];
page.on('pageerror', (e) => errors.push(e.message));
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 300)); });
page.on('request', (r) => urls.push(r.url()));
const steps = [];
const step = async (name, fn) => { try { await fn(); steps.push({ name, ok: true }); } catch (e) { steps.push({ name, ok: false, error: String(e.message).slice(0, 300) }); await page.screenshot({ path: SHOTS + '/falha-' + steps.length + '.png' }); } };
await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/); urls.length = 0;
await step('menu leva ao editor de modelos (lista original)', async () => { await page.getByRole('navigation').first().getByRole('button', { name: 'Marketing' }).click(); await page.getByRole('link', { name: 'Modelos de e-mail' }).click(); await page.waitForURL(/estudio\/modelos/); await page.locator('#agme-app button, #agme-app a').first().waitFor(); await page.waitForTimeout(800); await page.screenshot({ path: SHOTS + '/modelos-lista.png', fullPage: true }); });
await step('editor de e-mail com visualização', async () => {
  const api = await new Client().login('admin');
  const id = (await api.api('/r/modelos')).data.items[0].id;
  await page.goto(URL_ + '/dashboard/estudio/modelos?id=' + id); await page.locator('#agme-app [class*=agme]').first().waitFor(); await page.waitForTimeout(1500);
  await page.screenshot({ path: SHOTS + '/modelo-editor.png' });
});
await step('automações: lista e editor visual original', async () => {
  await page.goto(URL_ + '/dashboard/'); await page.getByRole('navigation').first().getByRole('button', { name: 'Marketing' }).click(); await page.getByRole('link', { name: 'Automações' }).click(); await page.waitForURL(/estudio\/automacoes/); await page.locator('#agme-auto button').first().waitFor(); await page.waitForTimeout(800);
  await page.screenshot({ path: SHOTS + '/automacoes-lista.png', fullPage: true });
  const api = await new Client().login('admin');
  const wf = (await api.raw('/wp-json/agme/v1/workflows', { headers: { 'X-WP-Nonce': api.boot.nonce } })); const list = await wf.json();
  const first = (list.items || list.workflows || list)[0];
  await page.goto(URL_ + '/dashboard/estudio/automacoes?id=' + first.id); await page.locator('#agme-auto [class*=agf]').first().waitFor(); await page.waitForTimeout(1500);
  await page.screenshot({ path: SHOTS + '/automacao-editor.png' });
});
await step('sem recursos do wp-admin e sem permissão para quem não é do marketing', async () => {
  assert(!urls.some((u) => /\/wp-admin\/|load-styles|load-scripts/.test(u)), urls.filter((u) => /wp-admin/.test(u)).slice(0, 3).join());
  const editor = await new Client().login('editora'); assert.equal((await editor.raw('/dashboard/estudio/modelos')).status, 403);
  assert.equal((await new Client().raw('/dashboard/estudio/modelos')).status, 302);
});
await step('todas as telas: menu real e originais em moldura, sem menu do wp-admin', async () => {
  await page.goto(URL_ + '/dashboard/telas'); await page.locator('main section a').first().waitFor({ timeout: 40000 });
  const links = await page.locator('main section a').evaluateAll((a) => a.map((x) => decodeURIComponent(x.getAttribute('href').split('p=')[1])));
  fs.writeFileSync(RESULTS + '/telas-menu.json', JSON.stringify(links, null, 1));
  await page.screenshot({ path: SHOTS + '/todas-as-telas.png', fullPage: true });
  const results = [];
  const unverifiable = /melhor-integrador/; // exige conta e token do Melhor Envio
  const selected = process.env.AP2_LEGACY_CORE_ONLY ? links.filter((p) => /^(index|profile|plugins|themes)\.php$/.test(p) || p === 'edit.php?post_type=product' || p === 'admin.php?page=wc-settings' || p === 'admin.php?page=wc-orders') : links.filter((p) => !unverifiable.test(p));
  for (const path of selected) {
    await page.goto(URL_ + '/dashboard/telas?p=' + encodeURIComponent(path), { waitUntil: 'load' });
    try {
      await page.locator('iframe').waitFor({ timeout: 40000 });
      const frame = await (await page.locator('iframe').elementHandle()).contentFrame();
      await frame.waitForLoadState('load', { timeout: 40000 });
      let text = '';
      for (let i = 0; i < 12 && text.trim().length < 20; i++) { text = (await frame.locator('body').innerText({ timeout: 20000 })).slice(0, 4000); if (text.trim().length < 20) await page.waitForTimeout(1000); }
      results.push({ path, chars: text.trim().length, problem: /erro crítico|Fatal error|não tem permissão|Cannot load/i.test(text), menu: await frame.locator('#adminmenuwrap').isVisible().catch(() => false) });
    } catch (e) { results.push({ path, error: String(e.message).slice(0, 120) }); }
    if (/elementor-settings|wc-settings$|path=\/analytics\/overview|taxonomy=product_brand/.test(path)) { await page.waitForTimeout(1500); await page.screenshot({ path: SHOTS + '/moldura-' + path.replace(/\W+/g, '-').slice(-40) + '.png' }); }
  }
  fs.writeFileSync(RESULTS + '/telas-abertura.json', JSON.stringify(results, null, 1));
  const bad = results.filter((r) => r.error || r.problem || r.menu || !r.chars);
  console.log('telas abertas:', results.length - bad.length, '/', results.length, JSON.stringify(bad.slice(0, 15)));
  assert.equal(bad.length, 0, bad.length + ' telas com problema');
});
await browser.close();
fs.writeFileSync(RESULTS + '/studio.json', JSON.stringify({ steps, errors }, null, 1));
console.log(steps.map((s) => (s.ok ? 'ok   ' : 'FALHOU ') + s.name + (s.error ? ' :: ' + s.error : '')).join('\n'), '\nerros:', [...new Set(errors)].slice(0, 6));

if (steps.some((s) => !s.ok)) process.exitCode = 1;
