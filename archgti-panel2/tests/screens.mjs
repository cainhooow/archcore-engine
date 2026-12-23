/* Capturas reais de todas as telas (4 larguras × 2 temas), fluxos e comparação com o ArchPanel 1.x. */
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { Client, env, EVIDENCE, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const OUT = EVIDENCE + '/screenshots';
const CMP = EVIDENCE + '/comparisons';
fs.rmSync(OUT, { recursive: true, force: true }); fs.mkdirSync(OUT + '/fluxos', { recursive: true }); fs.mkdirSync(CMP, { recursive: true });
const sizes = { mobile: 375, tablet: 768, desktop: 1366, wide: 1920 };
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'pt-BR', reducedMotion: 'reduce' });
const page = await context.newPage();
page.setDefaultTimeout(15000);
const report = { screens: [], overflow: [], errors: [] };
const ready = async () => { await page.locator('main h1, main [role=alert]').first().waitFor(); await page.locator('[aria-busy="true"]').first().waitFor({ state: 'detached' }).catch(() => {}); await page.waitForTimeout(120); };
const go = async (path) => { await page.goto(`${URL_}/dashboard/${path}`); await ready(); };
async function matrix(name, path) { process.env.SCR_TRACE && console.log("matrix", name, path);
  if (/^(modelos|automacoes|estudio|studio|archcore-studio)(\/|$)/.test(path)) return; // abrem no Studio nativo (tests/studio.mjs)
  await go(path);
  if (await page.locator('main > [role=alert]').count()) report.errors.push(name);
  for (const [label, width] of Object.entries(sizes)) {
    await page.setViewportSize({ width, height: 900 });
    for (const theme of ['light', 'dark']) {
      await page.evaluate((t) => (document.documentElement.dataset.theme = t), theme);
      const over = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      if (over > 1) report.overflow.push(`${name}@${width}:${over}`);
      const shot = `${OUT}/${name}--${label}--${theme}.jpg`;
      // Very tall pages exceed the JPEG encoder limit: keep the viewport capture and record the page height instead of aborting the matrix.
      await page.screenshot({ path: shot, type: 'jpeg', quality: 70, fullPage: true }).catch(async (e) => { if (!/encode/i.test(e.message)) throw e; (report.tall ||= []).push(`${name}@${width}:${await page.evaluate(() => document.documentElement.scrollHeight)}`); await page.screenshot({ path: shot, type: 'jpeg', quality: 70 }); });
    }
  }
  await page.setViewportSize({ width: 1366, height: 900 });
  report.screens.push(name);
}
await page.goto(URL_ + '/dashboard/login/');
await page.screenshot({ path: OUT + '/login--desktop--light.jpg' });
await page.setViewportSize({ width: 375, height: 800 }); await page.screenshot({ path: OUT + '/login--mobile--light.jpg' }); await page.setViewportSize({ width: 1366, height: 900 });
await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/);
const api = await new Client().login('admin');
for (const screen of (await api.api('/schema')).data.screens) {
  await matrix(screen.id, screen.id === 'inicio' ? '' : screen.id);
  if (screen.type !== 'resource') continue;
  const list = (await api.api('/r/' + screen.id)).data;
  if (list.can.open && list.items[0]) await matrix(screen.id + '-cadastro', `${screen.id}/${list.items[0].id}`);
  if (list.can.create) await matrix(screen.id + '-novo', `${screen.id}/novo`);
}

/* Fluxos completos */
let step = 0;
const shot = async (name) => { await page.waitForTimeout(250); await page.screenshot({ path: `${OUT}/fluxos/${String(++step).padStart(2, '0')}-${name}.jpg`, type: 'jpeg', quality: 75, fullPage: true }); };
const field = (key, root = page.locator('main')) => root.locator(`[data-field="${key}"]`).first();
const fill = async (key, v, root) => { const f = field(key, root); if (await f.locator('select').count()) return f.locator('select').selectOption(v); if (await f.locator('[role=switch]').count()) return f.locator('[role=switch]').setChecked(v); await f.locator('input, textarea').first().fill(v); };
const toast = () => page.locator('[role=status], [role=alert]').first().waitFor();
const create = async () => { await page.locator('main button[type=submit]').click(); await page.waitForURL((u) => !u.pathname.endsWith('/novo')); await ready(); };
const action = async (label, values = {}) => { const direct = page.getByRole('button', { name: label, exact: true }).first(); if (await direct.waitFor({ timeout: 2000 }).then(() => true, () => false)) await direct.click(); else { await page.getByRole('button', { name: 'Mais ações' }).click(); await page.getByRole('menuitem', { name: label, exact: true }).click(); } const d = page.getByRole('dialog', { name: label }); if (await d.waitFor({ timeout: 900 }).then(() => true, () => false)) { for (const [k, v] of Object.entries(values)) await fill(k, v, d); await shot('confirmacao-' + label.toLowerCase().replace(/\W+/g, '-')); await d.getByRole('button', { name: 'Confirmar' }).click(); } await toast(); await ready(); };

await go('produtos/novo?completo=1'); await fill('name', 'Camiseta Essencial'); await fill('type', 'variable');
if (!(await field('attributes').count())) { await page.locator('main').getByText('Variações', { exact: true }).first().click(); await field('attributes').waitFor(); }
await field('attributes').getByRole('button', { name: /^Adicionar/ }).click();
const attr = field('attributes').locator('fieldset').first(); await fill('name', 'Tamanho', attr);
for (const size of ['P', 'M', 'G']) { await field('options', attr).locator('input').fill(size); await field('options', attr).locator('input').press('Enter'); }
await fill('variation', true, attr); await fill('visible', true, attr); await shot('produto-novo'); await create(); await shot('produto-criado');
await action('Gerar variações');
if (!(await field('variations').count())) { await page.locator('main').getByText('Variações', { exact: true }).first().click(); } // sections are collapsed after the post-create reload
const rows = field('variations').locator('fieldset'); await rows.nth(2).waitFor();
for (let i = 0; i < 3; i++) { await fill('regular_price', '59,90', rows.nth(i)); await fill('stock_quantity', String(5 + i), rows.nth(i)); await fill('sku', `CAM-${i + 1}`, rows.nth(i)); }
await shot('variacoes-preenchidas'); await page.locator('main button[type=submit]').click(); await toast(); await ready(); await shot('variacoes-salvas');
await go('pedidos'); await shot('pedidos-lista'); await page.locator('tbody tr a').first().click(); await ready(); await shot('pedido-detalhe');
await action('Adicionar nota', { note: 'Cliente confirmou o endereço' }); await shot('pedido-com-nota');
await go('clientes?kind=buyer'); await shot('clientes-compradores'); await page.locator('tbody tr a').first().click(); await ready(); await shot('cliente-historico');
await go('campanhas/novo'); await fill('name', 'Coleção de verão'); await fill('subject', 'Chegou a coleção'); await shot('campanha-nova'); await create(); await shot('campanha-rascunho');
await action('Enviar teste', { email: 'teste@example.invalid' }); await shot('campanha-teste-enviado');
await go('unidade-registro'); await fill('hours_mon', '09:30-18:00'); await fill('exceptions', '12-25 fechado Natal'); await shot('configuracao-horarios'); await page.locator('main button[type=submit]').click(); await toast(); await shot('configuracao-salva');

await go('segmentos/novo'); await field('rules').getByRole('button', { name: 'Adicionar condição' }).click(); await field('rules').getByRole('button', { name: 'Adicionar grupo' }).click(); await shot('segmento-com-grupos');
await go('pedidos/novo'); await shot('pedido-manual');
await go('atualizacoes'); await shot('atualizacoes');

/* Legado sob /dashboard/legacy/wp-admin/ */
await go('rotas'); await fill('protect', true); await page.locator('main button[type=submit]').click(); await toast(); await shot('protecao-ligada');
await go('legado'); await shot('area-administracao-legada');
await page.getByRole('button', { name: 'Plugins' }).click(); await page.waitForURL(/legacy\/wp-admin\/plugins\.php/); await page.locator('#the-list').waitFor();
await page.screenshot({ path: OUT + '/legado--desktop--light.jpg', type: 'jpeg', quality: 75 }); report.legacyUrl = new URL(page.url()).pathname;
await go('rotas'); await fill('protect', false); await page.locator('main button[type=submit]').click(); await toast();

/* Comparação 1.x × 2.0 (convivência: os dois ativos) */
const keep = {};
const pairs = [['inicio', 'dashboard', ''], ['produtos', 'products', 'produtos'], ['pedidos', 'orders', 'pedidos'], ['clientes', 'customers', 'clientes'], ['cupons', 'coupons', 'cupons'], ['negocio', 'business-info', 'unidade-registro']];
execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; $r=activate_plugin("archgti-panel/archgti-panel.php"); if(is_wp_error($r)){fwrite(STDERR,$r->get_error_message());exit(1);} update_option("archpanel_mode","full");'], { stdio: ['ignore', 'ignore', 'pipe'] });
const grab = async (url) => { await page.goto(url); await page.waitForLoadState('networkidle'); return (await page.screenshot({ type: 'jpeg', quality: 75 })).toString('base64'); };
for (const [label, width] of [['desktop', 1366], ['mobile', 375]]) {
  await page.setViewportSize({ width, height: 900 });
  for (const [name, route, path] of pairs) {
    keep.old = await grab(`${URL_}/wp-admin/admin.php?page=archgti-panel&route=${route}`);
    keep.neo = await grab(`${URL_}/dashboard/${path}`);
    const sheet = await browser.newPage({ viewport: { width: width * 2 + 48, height: 940 } });
    await sheet.setContent(`<body style="margin:0;padding:12px;display:flex;gap:24px;font:600 15px sans-serif;background:#fff">${[['ArchPanel 1.3.x (wp-admin)', keep.old], ['ArchPanel 2.0 (/dashboard/)', keep.neo]].map(([t, img]) => `<figure style="margin:0"><figcaption style="height:24px">${t}</figcaption><img width="${width}" src="data:image/jpeg;base64,${img}"></figure>`).join('')}</body>`);
    await sheet.screenshot({ path: `${CMP}/${name}-${label}.jpg`, type: 'jpeg', quality: 75 });
    await sheet.close();
  }
}
await browser.close();
fs.writeFileSync(EVIDENCE + '/tests/screens.json', JSON.stringify({ at: new Date().toISOString(), ...report }, null, 1));
console.log('telas', report.screens.length, 'imagens', fs.readdirSync(OUT).length, 'fluxos', step, 'estouro', report.overflow.length, 'erros', report.errors.length, report.overflow.slice(0, 8), report.errors);
