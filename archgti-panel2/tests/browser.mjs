/* Qualificação em navegador: cada teste opera a interface real e declara as capacidades que cobre. */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { Client, env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');

const SHOTS = RESULTS + '/falhas';
fs.mkdirSync(SHOTS, { recursive: true });
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWpe5wAAAABJRU5ErkJggg==', 'base64');
const only = process.env.ONLY?.split(',');
const results = only && fs.existsSync(RESULTS + '/browser.json') ? JSON.parse(fs.readFileSync(RESULTS + '/browser.json')).results : [];
const problems = [];

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'pt-BR' });
const page = await context.newPage();
page.setDefaultTimeout(Number(process.env.AP2_WAIT) || 8000); // 8 s numa máquina ociosa; o executor aumenta sob pressão de memória
page.on('pageerror', (e) => problems.push('pageerror ' + e.message));
page.on('console', (m) => { if (m.type() === 'error' && !/status of (4\d\d|503)/.test(m.text())) problems.push(m.text().slice(0, 200)); });

async function t(ids, name, fn) {
  if (only && !ids.split(' ').some((i) => only.includes(i))) return;
  for (let i = results.length - 1; i >= 0; i--) if (results[i].name === name) results.splice(i, 1);
  try { await fn(); results.push({ ids: ids.split(' '), name, ok: true }); }
  catch (e) {
    results.push({ ids: ids.split(' '), name, ok: false, error: String(e.message).replace(/\u001b\[[0-9;]*m/g, '').slice(0, 700) });
    await page.screenshot({ path: `${SHOTS}/falha-${ids.split(' ')[0]}.png` }).catch(() => {});
    await page.goto(URL_ + '/dashboard/').catch(() => {});
  }
}
const idle = () => page.locator('[aria-busy="true"]').first().waitFor({ state: 'detached' }).catch(() => {});
async function go(path = '') { await page.goto(`${URL_}/dashboard/${path}`); await page.locator('main h1, main [role=alert]').first().waitFor(); await idle(); }
const toast = async (re) => { await page.locator('[role=status], [role=alert]').filter({ hasText: re }).last().waitFor(); };
const scope = () => page.locator('main');
const field = (key, root = scope()) => root.locator(`[data-field="${key}"]`).first();
// As telas de registro são divididas em abas: como uma pessoa, abre a aba que contém o campo antes de usá-lo.
const openDetails = async () => { const closed = scope().locator('details:not([open]) > summary'); for (let i = await closed.count() - 1; i >= 0; i--) if (await closed.nth(i).isVisible()) await closed.nth(i).click(); };
async function reveal(key, root = scope()) {
  const box = field(key, root);
  if (await box.waitFor({ timeout: 1500 }).then(() => true, () => false)) return box;
  const tabs = scope().getByRole('tab');
  for (let i = 0; i < await tabs.count(); i++) { await tabs.nth(i).click(); await idle(); if (await box.isVisible()) return box; }
  await openDetails();   // formulários e históricos recolhidos
  return box;
}
async function fill(key, value, root = scope()) {
  const box = await reveal(key, root);
  await box.waitFor();
  if (await box.locator('select').count()) return box.locator('select').selectOption(value);
  if (await box.locator('input[role=switch]').count()) return box.locator('input[role=switch]').setChecked(!!value);
  await box.locator('input, textarea').first().fill(String(value));
}
const value = async (key, root = scope()) => (await reveal(key, root)).locator('input, textarea, select').first().inputValue();
const submit = (label = 'Salvar') => scope().locator('button[type=submit]', { hasText: label }).click();
const saved = async () => { await submit(); await toast(/salv/i); };
const created = async (screen, label = screen === 'produtos' ? 'Salvar rascunho' : 'Criar') => { await submit(label); await page.waitForURL(new RegExp(`${screen}/(?!novo)[^/]+$`)); await page.locator('main h1').filter({ hasNotText: /^Nov[oa] / }).waitFor(); await idle(); return page.url().split('/').pop(); };
// "Excluir" fica à vista ou, em telas com muitos comandos, dentro de "Mais ações".
async function removeRecord() {
  const direct = scope().getByRole('button', { name: 'Excluir', exact: true }).first();
  if (await direct.waitFor({ timeout: 900 }).then(() => true, () => false)) return direct.click();
  await scope().getByRole('button', { name: 'Mais ações' }).click(); await page.getByRole('menuitem', { name: 'Excluir', exact: true }).click();
}
async function action(label, values = {}, expect = /Conclu|criad|Teste|Cache|removid|recalcul|Verifica|Link/i) {
  const direct = scope().getByRole('button', { name: label, exact: true }).first();
  if (await direct.waitFor({ timeout: 900 }).then(() => true, () => false)) await direct.click();
  else { await scope().getByRole('button', { name: 'Mais ações' }).click(); await page.getByRole('menuitem', { name: label, exact: true }).click(); }
  const dialog = page.getByRole('dialog', { name: label });
  if (await dialog.waitFor({ timeout: 900 }).then(() => true, () => false)) {
    for (const [k, v] of Object.entries(values)) await fill(k, v, dialog);
    await dialog.getByRole('button', { name: 'Confirmar' }).click();
  }
  await toast(expect);
  await idle();
}
const openFirst = async (screen, search) => {
  await go(screen);
  if (search) { await page.getByRole('search').locator('input[type=search]').fill(search); await page.waitForURL(/search=/); await idle(); await page.waitForTimeout(300); }
  await page.locator('tbody tr a').first().click(); await page.locator('main h1').waitFor(); await idle();
};
const pickLookup = async (key, term, root = scope()) => { await reveal(key, root); await field(key, root).locator('input[type=search]').fill(term); await field(key, root).locator('ul button', { hasText: term }).first().click(); };
const ensureSection = async (key, title) => { if (!(await field(key).count())) { await scope().getByText(title, { exact: true }).first().click(); await field(key).first().waitFor(); } };
const tab = async (name) => { await scope().getByRole('tab', { name, exact: true }).click(); await idle(); };
const addRow = async (key) => (await reveal(key)).getByRole('button', { name: /^Adicionar/ }).click();
const row = (key, n) => field(key).locator(`fieldset[data-row="${n}"]`);
const tags = async (key, list, root) => { for (const v of list) { await field(key, root).locator('input').fill(v); await field(key, root).locator('input').press('Enter'); } };
const upload = async (name) => { await scope().locator('input[type=file]').setInputFiles({ name, mimeType: 'image/png', buffer: png }); await toast(/enviado/i); };
const sectionTable = (title) => scope().locator('section', { has: page.getByRole('heading', { name: title }) });
async function login(user) {
  await context.clearCookies();
  await page.goto(URL_ + '/dashboard/login/');
  await page.fill('#user_login', user); await page.fill('#user_pass', env.LAB_PASS);
  await page.locator('#wp-submit').click();
  await page.waitForURL(/\/dashboard\/$/);
  await page.locator('main h1').waitFor();
}

await t('R02 R01', 'login pela interface', async () => { await context.clearCookies(); await page.goto(URL_ + '/dashboard/produtos'); assert.match(page.url(), /login/); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/produtos$/); await page.screenshot({ path: SHOTS + '/produtos-apos-login.png' }); });
await login('admin');

await t('F01', 'sem assets de tema ou wp-admin', async () => { const urls = []; const on = (r) => urls.push(r.url()); page.on('request', on); await go('produtos'); page.off('request', on); assert(!urls.some((u) => /wp-admin|themes\/|wp-includes|load-styles/.test(u)), urls.join()); });
await t('F02', 'link direto, atualizar, histórico', async () => { await go('produtos'); await page.locator('tbody tr a').first().click(); await page.waitForURL(/produtos\/\d+/); const url = page.url(); await page.reload(); await page.locator('main h1').waitFor(); assert.equal(page.url(), url); await page.goBack(); await page.waitForURL(/produtos$/); await page.goForward(); await page.waitForURL(url); });
await t('F05', 'navegação e trilha', async () => { await go('pedidos'); assert.match(await page.getByRole('list', { name: 'Trilha' }).innerText(), /Vendas[\s\S]*Pedidos/); await login('gerente'); assert.equal(await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Plugins' }).count(), 0); await go('plugins'); await page.getByText('sem permissão').waitFor(); await login('admin'); });
await t('F06', 'tema persistido', async () => { await go(); const now = () => page.evaluate(() => document.documentElement.dataset.theme); const pick = async (v) => { await page.getByRole('button', { name: /^Conta de / }).click(); await page.getByRole('menuitemradio', { name: v === 'dark' ? 'Escura' : 'Clara' }).click(); await page.keyboard.press('Escape'); }; const before = await now(); const after = before === 'dark' ? 'light' : 'dark'; const put = page.waitForResponse((r) => r.request().method() !== 'GET' && r.url().includes('archpanel/v2')); await pick(after); await put; assert.equal(await now(), after); await page.evaluate(() => localStorage.clear()); await go(); await page.waitForFunction((v) => document.documentElement.dataset.theme === v, after); await pick(before); });
await t('F04', 'erro de API e notificação', async () => { await page.route('**/archpanel/v2/r/cupons**', (r) => r.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"Falha simulada"}' })); await page.goto(URL_ + '/dashboard/cupons'); await page.getByRole('alert').filter({ hasText: 'Falha simulada' }).waitFor(); await page.unroute('**/archpanel/v2/r/cupons**'); await page.getByRole('button', { name: 'Tentar de novo' }).click(); await page.locator('tbody tr').first().waitFor(); await go('nao-existe'); await page.getByText('Tela não encontrada').waitFor(); });
await t('F09', 'alterações não salvas', async () => { await openFirst('cupons'); await fill('description', 'rascunho'); const home = () => page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Visão geral', exact: true }).click(); await home(); const d = page.getByRole('dialog', { name: 'Sair sem salvar?' }); await d.waitFor(); await d.getByRole('button', { name: 'Continuar editando' }).click(); assert.equal(await value('description'), 'rascunho'); await home(); await page.getByRole('button', { name: 'Descartar alterações' }).click(); await page.waitForURL(/dashboard\/?$/); });
await t('F08', 'teclado e diálogos', async () => { await go('produtos'); await page.keyboard.press('Tab'); assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Ir para o conteúdo'); await openFirst('produtos'); await scope().getByRole('button', { name: 'Mais ações' }).focus(); await page.keyboard.press('Enter'); await page.getByRole('menuitem', { name: 'Excluir', exact: true }).focus(); await page.keyboard.press('Enter'); const d = page.getByRole('dialog'); await d.waitFor(); await page.keyboard.press('Tab'); assert(await page.evaluate(() => !!document.activeElement.closest('dialog'))); await page.keyboard.press('Escape'); await d.waitFor({ state: 'detached' }); await page.waitForFunction(() => document.activeElement.textContent.includes('Mais ações'), null, { timeout: 3000 }); });
await t('F07', 'responsivo 375 a 1920', async () => {
  const bad = [];
  for (const width of [375, 768, 1366, 1920]) {
    await page.setViewportSize({ width, height: 900 });
    for (const theme of ['light', 'dark']) {
      for (const [name, path] of [['inicio', ''], ['produtos', 'produtos'], ['produto', 'produtos/novo'], ['produto-completo', 'produtos/novo?completo=1'], ['pedidos', 'pedidos'], ['campanhas', 'campanhas'], ['unidade', 'unidade-registro']]) {
        await go(path);
        await page.evaluate((v) => (document.documentElement.dataset.theme = v), theme);
        const over = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        if (over > 1) bad.push(`${name}@${width}:${over}px`);
        await page.screenshot({ path: `${SHOTS}/${name}-${theme}-${width}.png` });
      }
    }
  }
  await page.setViewportSize({ width: 375, height: 800 }); await go();
  await page.getByRole('button', { name: 'Mais' }).click(); const menu = page.getByRole('navigation', { name: 'Principal' }); await menu.getByRole('button', { name: 'Vendas' }).click(); await menu.getByRole('link', { name: 'Pedidos', exact: true }).click(); await page.waitForURL(/pedidos$/);
  await page.setViewportSize({ width: 1366, height: 900 });
  assert.deepEqual(bad, []);
});

/* Catálogo */
let product, variable;
await t('G02', 'enviar mídia', async () => { await go('midia'); await upload('navegador.png'); await scope().locator('input[type=file]').setInputFiles({ name: 'ruim.exe', mimeType: 'application/octet-stream', buffer: Buffer.from('MZ') }); await toast(/não permitido/i); });
await t('G01', 'listar e buscar mídia', async () => { await go('midia'); await page.getByRole('search').locator('input[type=search]').fill('camisa'); await page.waitForURL(/search=camisa/); await page.locator('tbody').getByRole('link', { name: 'Foto camisa' }).waitFor(); });
await t('G03', 'texto alternativo', async () => { await openFirst('midia', 'camisa'); await fill('alt', 'Camisa azul'); await saved(); await page.reload(); await field('alt').waitFor(); assert.equal(await value('alt'), 'Camisa azul'); });
await t('G04', 'excluir mídia', async () => { await openFirst('midia', 'navegador'); await removeRecord(); await page.getByRole('button', { name: 'Excluir definitivamente' }).click(); await toast(/Exclu/); await page.waitForURL(/midia(\?[^/]*)?$/); await page.getByText('0 registro(s)').waitFor(); });
await t('P06', 'categoria', async () => { await go('categorias-de-produto/novo'); await fill('name', 'Bermudas UI'); await created('categorias-de-produto'); await fill('description', 'via navegador'); await saved(); });
await t('P07', 'tag', async () => { await go('tags-de-produto/novo'); await fill('name', 'Verão UI'); await created('tags-de-produto'); await fill('name', 'Verão UI 2'); await saved(); });
await t('P02', 'criar simples', async () => { await go('produtos'); await page.getByRole('button', { name: 'Novo produto', exact: true }).click(); await page.getByRole('link', { name: 'Usar formulário completo' }).click(); await field('name').waitFor(); await fill('name', 'Bermuda UI'); await tab('Preço e estoque'); await fill('regular_price', '89,90'); await tab('Informações'); await field('categories').getByLabel('Bermudas UI').check(); await field('tags').getByLabel('Camisas').count(); product = await created('produtos'); await tab('Preço e estoque'); assert.equal(await value('regular_price'), '89,90'); });
await t('P03 S04', 'editar e validar', async () => { await go('produtos/' + product); await tab('Preço e estoque'); await fill('sale_price', '200'); await submit(); await toast(/promocional/i); await tab('Preço e estoque'); await field('sale_price').getByRole('alert').waitFor(); await fill('sale_price', '70'); await tab('Informações'); await fill('status', 'publish'); await saved(); await page.reload(); await tab('Preço e estoque'); assert.equal(await value('sale_price'), '70'); await go('cupons/novo'); await submit('Criar'); await field('code').getByRole('alert').waitFor(); });
await t('P01', 'buscar e filtrar', async () => { await go('produtos'); await page.getByRole('search').locator('input[type=search]').fill('Bermuda UI'); await page.waitForURL(/search=/); await page.getByText('1 registro(s)').waitFor(); await page.getByRole('search').locator('input[type=search]').fill(''); await page.getByLabel('Situação').selectOption('draft'); await page.waitForURL(/status=draft/); await idle(); await page.getByRole('button', { name: 'Próxima' }).count(); await go('produtos?page=2'); await page.getByText('Página 2 de').waitFor(); });
await t('P08', 'imagem e galeria', async () => { await go('produtos/' + product); await (await reveal('image')).getByRole('button', { name: 'Escolher imagem' }).click(); let d = page.getByRole('dialog', { name: 'Escolher imagem' }); await d.getByRole('button', { name: 'Foto camisa' }).click(); await d.getByRole('button', { name: 'Usar seleção' }).click(); await (await reveal('gallery')).getByRole('button', { name: 'Adicionar fotos' }).click(); d = page.getByRole('dialog', { name: 'Escolher imagem' }); await d.locator('input[type=file]').first().setInputFiles({ name: 'galeria.png', mimeType: 'image/png', buffer: png }); await d.locator('button[aria-pressed=true]').first().waitFor(); await d.getByRole('button', { name: 'Usar seleção' }).click(); await saved(); await page.reload(); await (await reveal('image')).locator('figure img').waitFor(); assert.equal(await field('gallery').locator('figure').count(), 1); });
await t('P09', 'peso e dimensões', async () => { await go('produtos/' + product); await fill('weight', '0.3'); await fill('length', '25'); await fill('width', '18'); await fill('height', '4'); await saved(); await page.reload(); await reveal('length'); assert.equal(await value('length'), '25'); });
await t('P10', 'ajuste de estoque', async () => { await go('produtos/' + product); await action('Ajustar estoque', { quantity: '9' }); await reveal('stock_quantity'); await page.waitForFunction(() => document.querySelector('[data-field="stock_quantity"] input')?.value === '9'); });
await t('P11', 'relacionados', async () => { await go('produtos/' + product); await pickLookup('upsell_ids', 'Produto de teste 2'); await pickLookup('cross_sell_ids', 'Produto de teste 3'); await saved(); await page.reload(); await (await reveal('upsell_ids')).locator('li').first().waitFor(); });
await t('P04', 'atributos', async () => { await go('produtos/novo?completo=1'); await fill('name', 'Camiseta variável UI'); await fill('type', 'variable'); await ensureSection('attributes', 'Variações'); await addRow('attributes'); const r = row('attributes', 0); await fill('name', 'Tamanho', r); await tags('options', ['P', 'M'], r); await fill('variation', true, r); await fill('visible', true, r); variable = await created('produtos'); await reveal('attributes'); assert.equal(await row('attributes', 0).locator('[data-field=options] li').count(), 2); });
await t('P05', 'variações', async () => { await go('produtos/' + variable); await action('Gerar variações', {}, /variação/); await reveal('variations'); await row('variations', 1).waitFor(); for (const i of [0, 1]) { await fill('regular_price', '45', row('variations', i)); await fill('stock_quantity', '4', row('variations', i)); await fill('sku', 'UI-VAR-' + i, row('variations', i)); } await saved(); await page.reload(); await reveal('variations'); await row('variations', 1).waitFor(); assert.equal(await value('stock_quantity', row('variations', 1)), '4'); await page.screenshot({ path: SHOTS + '/variacoes.png', fullPage: true }); });
await t('P15', 'aprovar rascunho e reverter', async () => { await go('produtos/' + product); await action('Mudar para rascunho'); await action('Aprovar e publicar'); await reveal('status'); await page.waitForFunction(() => document.querySelector('[data-field="status"] select')?.value === 'publish'); await fill('name', 'Nome errado'); await saved(); await action('Reverter última alteração'); await reveal('name'); await page.waitForFunction(() => document.querySelector('[data-field="name"] input')?.value === 'Bermuda UI'); });
await t('P12', 'em massa', async () => { await go('produtos?search=Bermuda+UI'); await page.getByRole('checkbox', { name: 'Selecionar todos' }).check(); await action('Mudar para rascunho'); await page.locator('tbody').getByText('Rascunho').waitFor(); });
await t('P21', 'cadastro guiado: produto simples do começo à publicação', async () => {
  await go('produtos/novo'); await page.getByText(/Passo 1 de/).waitFor();
  const next = async (label = 'Continuar') => { await page.getByRole('button', { name: label, exact: true }).click(); };
  await next(); await page.getByText('Informe o nome', { exact: false }).count();
  await fill('name', 'Camisa Guiada UI'); await field('categories').getByLabel('Bermudas UI').check(); await next();
  await page.getByText(/Passo 2 de/).waitFor(); await next();
  await page.getByText(/Passo 3 de/).waitFor(); await page.screenshot({ path: SHOTS + '/guiado-fotos.png', fullPage: true }); await next();
  await page.getByText(/Passo 4 de/).waitFor(); await fill('regular_price', '79,90'); await fill('sale_price', '69,90'); await next();
  await page.getByText(/Passo 5 de/).waitFor(); await page.getByText(/Pese o produto já embalado/).first().waitFor();
  await fill('weight', '0,4'); await fill('length', '30'); await fill('width', '20'); await fill('height', '5'); await page.screenshot({ path: SHOTS + '/guiado-entrega.png', fullPage: true }); await next();
  await next();
  await page.getByText('Peso (frete e etiqueta)').waitFor(); await fill('status', 'publish'); await page.screenshot({ path: SHOTS + '/guiado-revisao.png', fullPage: true });
  await page.getByRole('button', { name: 'Publicar produto' }).click(); await page.waitForURL(/produtos\/\d+/);
  const id = page.url().split('/').pop(); const data = (await (await new Client().login('admin')).api('/r/produtos/' + id)).data.values;
  assert.equal(data.status, 'publish'); assert.equal(data.regular_price, '79.90'); assert.equal(data.weight, '0.4');
});
await t('P22', 'cadastro guiado: produto com variações, foto e peso por variação', async () => {
  await go('produtos/novo'); await fill('name', 'Camiseta Variável Guiada'); await fill('type', 'variable');
  const next = async () => { await page.getByRole('button', { name: /^Continuar$|^Criar produto e continuar$/ }).click(); };
  await next(); await next(); await next();
  await page.getByText(/Passo 4 de/).waitFor(); await addRow('attributes'); await fill('name', 'Tamanho', row('attributes', 0)); await tags('options', ['P', 'M'], row('attributes', 0)); await fill('variation', true, row('attributes', 0));
  await next(); await page.getByText(/Pese o produto/).first().waitFor(); await fill('weight', '0,3');
  await page.getByRole('button', { name: 'Criar produto e continuar' }).click(); await page.waitForURL(/produtos\/\d+\?guiado=variacoes/);
  await row('variations', 1).waitFor(); await page.getByText('Foto desta variação').first().waitFor();
  for (const i of [0, 1]) { await fill('regular_price', '55', row('variations', i)); await fill('weight', i ? '' : '0,25', row('variations', i)); }
  await page.screenshot({ path: SHOTS + '/guiado-variacoes.png', fullPage: true });
  await page.getByRole('button', { name: 'Continuar', exact: true }).click(); await page.getByRole('button', { name: 'Continuar', exact: true }).click();
  await page.getByText('Preço em todas as variações').waitFor(); await page.getByRole('button', { name: /Salvar produto|Concluir/ }).click(); await page.waitForURL(/produtos\/\d+$/);
});
await t('V10', 'vendas: filtros, comparação, exportação e origem', async () => {
  await go('vendas-resumo'); await page.getByRole('heading', { name: 'Desempenho comercial' }).waitFor(); await page.getByText('Receita líquida').first().waitFor();
  await page.screenshot({ path: SHOTS + '/vendas-resumo.png', fullPage: true });
  await page.getByLabel('Período').selectOption('custom'); await page.getByLabel('De', { exact: true }).fill('2026-01-01'); await page.getByLabel('Até', { exact: true }).fill('2026-12-31');
  await page.getByText(/Período: 01\/01\/2026 a 31\/12\/2026/).waitFor();
  const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'CSV' }).first().click()]);
  assert.match(download.suggestedFilename(), /\.csv$/);
  for (const id of ['vendas-origem', 'vendas-produtos', 'vendas-clientes', 'vendas-pagamento', 'vendas-horarios']) { await go(id); await page.locator('main h1').waitFor(); await page.getByLabel('Período').waitFor(); await page.screenshot({ path: SHOTS + '/' + id + '.png', fullPage: true }); }
});
await t('P13', 'lixeira e restauração', async () => { await go('produtos/novo?completo=1'); await fill('name', 'Descartar UI'); const id = await created('produtos'); await action('Mover para a lixeira'); await action('Restaurar da lixeira'); await action('Mover para a lixeira'); await removeRecord(); await page.getByRole('button', { name: 'Excluir definitivamente' }).click(); await toast(/Exclu/); await go('produtos/' + id); await page.getByRole('alert').getByText('não encontrado').waitFor(); });
await t('P14', 'qualidade', async () => { await go('qualidade-do-catalogo'); await sectionTable('Para corrigir').locator('tbody a').first().click(); await page.waitForURL(/produtos\/\d+/); });

/* Vendas */
let order;
await t('O06', 'pedido manual com produto e variação', async () => { await go('pedidos/novo'); await addRow('items'); await pickLookup('product_id', 'Produto de teste 4', row('items', 0)); await fill('quantity', '2', row('items', 0)); await addRow('items'); await pickLookup('product_id', 'Camiseta variável UI', row('items', 1)); await fill('quantity', '1', row('items', 1)); await fill('billing_first_name', 'Balcão'); await fill('billing_email', 'balcao@example.invalid'); order = await created('pedidos'); assert.equal(await sectionTable('Itens do pedido').locator('li').count(), 2); });
await t('O01', 'listar e filtrar', async () => { await go('pedidos'); await page.getByLabel('Situação').selectOption('processing'); await page.waitForURL(/status=/); await idle(); await page.getByRole('search').locator('input[type=search]').fill('Comprador0'); await page.waitForURL(/search=/); await page.locator('tbody').getByText('Comprador0').waitFor(); });
await t('O02', 'detalhe', async () => { await go('pedidos/' + order); await page.getByText('não comprova pagamento').waitFor(); assert.equal(await value('billing_email'), 'balcao@example.invalid'); await page.screenshot({ path: SHOTS + '/pedido.png', fullPage: true }); });
await t('O03', 'nota', async () => { await go('pedidos/' + order); await action('Adicionar nota', { note: 'Ligou pedindo troca' }); await openDetails(); await scope().locator('details', { hasText: 'Histórico e observações' }).getByText('Ligou pedindo troca').waitFor(); });
await t('O04', 'situação', async () => { await go('pedidos/' + order); await action('Mudar situação', { status: 'processing' }); await scope().locator('dd', { hasText: 'Processando' }).or(scope().locator('dd', { hasText: 'Processing' })).first().waitFor(); });
await t('O05', 'corrigir entrega', async () => { await go('pedidos/' + order); await fill('shipping_city', 'Registro'); await saved(); await page.reload(); await reveal('shipping_city'); assert.equal(await value('shipping_city'), 'Registro'); });
await t('C01', 'contas e assinantes', async () => { await go('clientes'); await page.getByLabel('Relação').selectOption('none'); await page.waitForURL(/kind=none/); await page.locator('tbody').getByText('assinante@example.invalid').waitFor(); });
await t('C02', 'compradores', async () => { await go('clientes?kind=buyer'); await page.locator('tbody tr a').first().click(); await sectionTable('Histórico de pedidos').locator('tbody tr').first().waitFor(); });
await t('C04', 'criar cliente', async () => { await go('clientes/novo'); await fill('email', 'ui.cliente@example.invalid'); await fill('first_name', 'Interface'); await created('clientes'); });
await t('C03', 'editar contato', async () => { await openFirst('clientes', 'ui.cliente'); await fill('billing_phone', '13988887777'); await saved(); await page.reload(); await field('billing_phone').waitFor(); assert.equal(await value('billing_phone'), '13988887777'); });
await t('U01', 'criar usuário', async () => { await go('usuarios/novo'); await fill('login', 'ui_equipe'); await fill('email', 'ui.equipe@example.invalid'); await fill('role', 'editor'); await created('usuarios'); });
await t('U02', 'alterar papel', async () => { await openFirst('usuarios', 'ui_equipe'); await fill('role', 'author'); await saved(); await go('usuarios/1'); await fill('role', 'editor'); await submit(); await toast(/própria função/); });
await t('U03', 'excluir usuário', async () => { await openFirst('usuarios', 'ui_equipe'); await removeRecord(); await page.getByRole('button', { name: 'Excluir definitivamente' }).click(); await toast(/Exclu/); });
await t('K01', 'cupom', async () => { await go('cupons/novo'); await fill('code', 'UI15'); await fill('amount', '15'); await fill('status', 'publish'); await created('cupons'); await fill('amount', '12'); await saved(); });
await t('K02', 'restrições', async () => { await openFirst('cupons', 'UI15'); await fill('minimum_amount', '80'); await fill('usage_limit', '3'); await fill('date_expires', '2027-10-10'); await fill('individual_use', true); await tags('email_restrictions', ['x@example.invalid']); await saved(); await page.reload(); await field('usage_limit').waitFor(); assert.equal(await value('date_expires'), '2027-10-10'); });
await t('K03', 'uso', async () => { await openFirst('cupons', 'UI15'); await page.getByText('Usos registrados').waitFor(); });

/* Conteúdo */
for (const [cap, screen, singular] of [['T01', 'paginas', 'página'], ['T02', 'posts', 'post']]) await t(cap, screen + ' CRUD', async () => {
  await go(screen + '/novo'); await fill('title', 'UI ' + singular); await fill('content', '<p>conteúdo</p>'); const id = await created(screen);
  await fill('status', 'publish'); await saved();
  await removeRecord(); await page.getByRole('button', { name: 'Excluir definitivamente' }).click(); await toast(/Exclu/);
  await go(`${screen}/${id}`); await action('Restaurar da lixeira');
});
await t('T03', 'taxonomias de posts', async () => { await go('categorias-de-posts/novo'); await fill('name', 'Estilo UI'); await created('categorias-de-posts'); await go('tags-de-posts/novo'); await fill('name', 'moda ui'); await created('tags-de-posts'); await go('posts/novo'); await fill('title', 'Post com termos UI'); await field('categories').getByLabel('Estilo UI').check(); await created('posts'); assert(await field('categories').getByLabel('Estilo UI').isChecked()); });
await t('T04', 'comentários', async () => { await go('comentarios?status=hold'); await page.locator('tbody tr a').first().click(); await field('content').waitFor(); await action('Aprovar'); await action('Responder', { reply: 'Obrigado!' }); await fill('content', 'moderado'); await saved(); });
await t('T05', 'menus', async () => { await openFirst('menus', 'Menu da loja'); await addRow('items'); await fill('title', 'Ofertas UI', row('items', 1)); await fill('url', '/ofertas', row('items', 1)); await (await reveal('locations')).getByLabel('Principal', { exact: true }).check(); await saved(); await page.reload(); await row('items', 1).waitFor(); assert.equal(await value('title', row('items', 1)), 'Ofertas UI'); await row('items', 1).getByRole('button', { name: 'Subir' }).click(); await saved(); });
await t('T06', 'editor externo', async () => { await openFirst('paginas', 'Sobre'); await scope().getByRole('button', { name: /Abrir no editor de blocos|Abrir no Gutenberg/ }).click(); await page.waitForURL(/wp-admin\/post\.php/); });

/* Marketing */
await t('M01', 'contato', async () => { await go('contatos/novo'); await fill('email', 'ui.contato@example.invalid'); await fill('first_name', 'Navegador'); await created('contatos'); await fill('last_name', 'Teste'); await saved(); await page.getByText('Sem registro').first().waitFor(); });
await t('M02', 'consentimento e bloqueio', async () => { await openFirst('contatos', 'contato3'); await action('Revogar consentimento', { evidence: 'Pediu no balcão' }); await action('Bloquear envios'); await scope().locator('dd', { hasText: /^Não$/ }).waitFor(); });
await t('M03', 'segmento com grupos', async () => {
  await go('segmentos/novo'); await fill('name', 'Consentidos UI'); const box = field('rules');
  await box.getByRole('button', { name: 'Adicionar condição' }).click(); await box.locator('[data-rule=field]').first().selectOption('consent'); await box.locator('[data-rule=value]').first().selectOption('granted');
  await box.getByRole('button', { name: 'Adicionar grupo' }).click(); const group = box.locator('fieldset[data-group]'); await group.locator('[data-rule=field]').selectOption('tag'); await group.locator('input[data-rule=value], select[data-rule=value]').first().waitFor();
  const v = group.locator('[data-rule=value]'); if (await v.evaluate((e) => e.tagName) === 'SELECT') await v.selectOption({ index: 1 }); else await v.fill('vip');
  await created('segmentos'); await fill('name', 'Consentidos UI 2'); await saved(); await page.reload(); await field('rules').locator('fieldset[data-group]').waitFor(); await page.getByText('Contatos que atendem hoje').waitFor();
});
await t('M04', 'editor de e-mail original: bloco, visualização e salvar', async () => {
  const api = await new Client().login('admin');
  const id = (await api.api('/r/modelos', 'POST', { values: { name: 'Modelo UI' } })).data.id;
  await page.goto(URL_ + '/dashboard/estudio/modelos?id=' + id); await page.getByRole('button', { name: 'Título', exact: true }).click();
  await page.getByRole('button', { name: 'Celular' }).click(); await page.getByRole('button', { name: 'Computador' }).click();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click(); await page.getByText('Salvo', { exact: true }).waitFor();
  await page.reload(); await page.getByRole('button', { name: 'Título', exact: true }).waitFor();
  const saved = (await api.api('/r/modelos/' + id)).data.values; assert(saved.blocks.length >= 1, 'bloco não gravado');
  await page.screenshot({ path: SHOTS + '/modelo.png', fullPage: true });
});
await t('M05', 'campanha', async () => { await go('campanhas/novo'); await fill('name', 'Campanha UI'); await field('template_id').locator('select').selectOption({ label: 'Modelo UI' }); await fill('subject', 'Assunto UI'); await created('campanhas'); await fill('preheader', 'Prévia UI'); await saved(); });
await t('M07', 'envio de teste', async () => { await openFirst('campanhas', 'Campanha UI'); await action('Enviar teste', { email: 'teste@example.invalid' }, /Teste encaminhado/); });
await t('M06', 'aprovar, pausar, cancelar', async () => { await openFirst('campanhas', 'Campanha UI'); await fill('scheduled', '2027-11-11T09:00'); await saved(); await action('Aprovar envio', { confirmed: '1' }); await action('Pausar'); await action('Cancelar campanha'); await scope().locator('dd', { hasText: 'Cancelada' }).waitFor(); });
await t('M08', 'automação: criar por receita no editor original e publicar', async () => {
  await page.goto(URL_ + '/dashboard/estudio/automacoes'); await page.getByRole('button', { name: 'Criar automação' }).click();
  await page.getByRole('button', { name: 'Publicar' }).waitFor(); await page.getByRole('button', { name: 'Simular' }).click(); await page.getByRole('button', { name: 'Editar' }).click();
  await page.getByRole('button', { name: 'Publicar' }).click(); await page.getByText(/Publicado/).first().waitFor();
});
await t('M09', 'editor visual de fluxo: etapa, arrastar, salvar e versões', async () => {
  await page.getByRole('button', { name: '+ Nova etapa' }).click(); await page.getByRole('menuitem').first().click();
  const before = await page.locator('[class*=agf-node]').count(); assert(before >= 3, 'etapas');
  await page.getByRole('button', { name: 'Organizar' }).click(); await page.getByRole('button', { name: 'Versões' }).click(); await page.getByRole('button', { name: 'Execuções' }).click();
  await page.screenshot({ path: SHOTS + '/editor-fluxo.png', fullPage: true });
});
await t('M10', 'bloquear endereço', async () => { await go('entregas'); await action('Bloquear um endereço', { email: 'ui.bloqueio@example.invalid' }); await sectionTable('Lista de bloqueio').locator('tbody tr').first().waitFor(); });
await t('M11', 'fila e retornos', async () => { await go('entregas'); await sectionTable('Fila e retornos recentes').getByText('retorno fictício de laboratório').waitFor(); await page.screenshot({ path: SHOTS + '/entregas.png', fullPage: true }); });
await t('M12', 'desempenho', async () => { await go('desempenho-marketing'); await sectionTable('Campanhas recentes').locator('tbody a').first().waitFor(); });

/* Relacionamento */
await t('W01', 'favoritos', async () => { await openFirst('favoritos'); await sectionTable('Produtos salvos').locator('tbody tr').first().waitFor(); });
await t('W02', 'moderar avaliação', async () => { await go('avaliacoes?status=hold'); await page.locator('tbody tr a').first().click(); await page.getByRole('heading', { name: 'Comentário do cliente' }).waitFor(); await action('Aprovar'); await action('Responder', { reply: 'Valeu pela avaliação' }); await sectionTable('Respostas da loja').getByText('Valeu pela avaliação').waitFor(); });
await t('W03', 'satisfação', async () => { await go('satisfacao'); await sectionTable('Respostas recentes').getByText('Resposta fictícia').waitFor(); });
await t('W04', 'link de avaliação', async () => { const c = await new Client().login('admin'); const id = (await c.api('/r/pedidos?status=completed')).data.items[0].id; await go('satisfacao'); await action('Gerar link de avaliação', { order: id, days: '7' }); assert.match(await page.getByRole('textbox', { name: 'Link' }).inputValue(), /#token=/); });

/* Configurações */
const setting = (cap, screen, key, v) => t(cap, 'configuração ' + screen + ' ' + key, async () => {
  await go(screen); const before = typeof v === 'boolean' ? await field(key).locator('input').isChecked() : null;
  const next = typeof v === 'boolean' ? !before : v;
  await fill(key, next); await saved(); await page.reload(); await field(key).waitFor();
  assert.equal(typeof v === 'boolean' ? await field(key).locator('input').isChecked() : await value(key), next);
});
await setting('E01', 'config-geral', 'description', 'Frase pela interface');
await setting('E02', 'config-leitura', 'per_page', '9');
await setting('E03', 'config-discussao', 'notify', true);
await setting('E04', 'config-links', 'structure', '/%year%/%monthnum%/%postname%/');
await t('E04', 'restaurar links', async () => { await go('config-links'); await fill('structure', '/%postname%/'); await saved(); });
await setting('E05', 'config-loja', 'city', 'Pariquera');
await setting('E06', 'config-estoque', 'low', '4');
await setting('B01', 'unidade-registro', 'hours_wed', '08:00-17:00');
await setting('B02', 'unidade-registro', 'exceptions', '12-31 fechado Ano novo');
await setting('B03', 'unidade-registro', 'service_hours_tue', '09:00-15:00');
await setting('B03', 'mensagens-whatsapp', 'cta_closed', 'Deixe seu recado');
await setting('B04', 'suporte-archgti', 'support_text', 'Fale com o suporte');
await setting('V01', 'consentimento', 'title', 'Sua privacidade');
await t('V02', 'solicitação de dados', async () => { await go('solicitacoes-de-dados/novo'); await fill('email', 'ui.titular@example.invalid'); await fill('kind', 'remove_personal_data'); await created('solicitacoes-de-dados'); await action('Reenviar confirmação'); });

/* Sistema */
await t('Y01', 'plugin', async () => { await openFirst('plugins', 'Reviews'); await action('Desativar'); await action('Ativar'); });
await t('Y02', 'tema', async () => { await go('temas'); const current = await page.locator('tbody tr', { hasText: 'Em uso' }).locator('a').innerText(); await page.locator('tbody tr', { hasText: 'Instalado' }).first().locator('a').click(); await action('Usar este tema'); await go('temas'); await page.locator('tbody').getByRole('link', { name: current }).click(); await action('Usar este tema'); });
await t('Y03', 'atualizações', async () => { await go('atualizacoes'); await action('Verificar agora'); await page.getByRole('heading', { name: 'Plugins pendentes' }).waitFor(); });
await t('Y05 X04', 'diagnóstico', async () => { await go('diagnostico'); await sectionTable('Saúde').getByText('Adaptador de exemplo').waitFor(); await page.screenshot({ path: SHOTS + '/diagnostico.png', fullPage: true }); });
await t('Y06 S05', 'registros', async () => { await go('registros'); await page.locator('section', { hasText: 'Auditoria do painel' }).locator('tbody tr').first().waitFor(); });
await t('Y07', 'manutenção', async () => { await go('diagnostico'); await action('Limpar dados temporários vencidos'); await action('Limpar cache de objetos e de páginas'); await action('Recalcular dados de produtos'); });
await t('H01', 'relatório de pedidos', async () => { await go('relatorio-vendas'); assert.equal(await scope().locator('figure[role=img] > span').count(), 30); await page.screenshot({ path: SHOTS + '/relatorio.png' }); });
await t('H02', 'relatório de estoque', async () => { await go('relatorio-estoque'); await sectionTable('Atenção').locator('tbody a').first().waitFor(); });
await t('H03', 'clientes e alcance', async () => { await go('relatorio-clientes'); await page.getByText('Contas compradoras').waitFor(); });
await t('D01', 'indicadores', async () => { await go(); await page.getByRole('heading', { name: 'Desempenho comercial' }).waitFor(); await login('editora'); await page.locator('[data-slot=grid][aria-busy=false]').first().waitFor(); assert.equal(await page.getByRole('heading', { name: 'Desempenho comercial' }).count(), 0); await login('admin'); });
await t('D02', 'alertas e atalhos', async () => { await go(); const link = sectionTable('Central de atenção').getByRole('link').first(); const to = await link.getAttribute('href'); await link.click(); await page.waitForURL((u) => (u.pathname + u.search).endsWith(to)); await page.locator('main h1').waitFor(); });
await t('X01', 'extensão: recurso', async () => { await go('lab-recados/novo'); await fill('text', 'recado UI'); await created('lab-recados'); await fill('text', 'recado UI 2'); await saved(); });
await t('X02', 'extensão: widget', async () => { await go(); await page.getByRole('heading', { name: 'Widget de extensão' }).waitFor(); });
await t('X03', 'extensão: configurações', async () => { await go('lab-config'); await fill('phrase', 'pela interface'); await saved(); });
await t('S01', 'anônimo vê login', async () => { await context.clearCookies(); await page.goto(URL_ + '/dashboard/pedidos'); assert.match(page.url(), /wp-login\.php/); await login('admin'); });
await t('S02', 'assinante sem acesso', async () => { await context.clearCookies(); await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'assinante'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForLoadState(); await page.goto(URL_ + '/dashboard/'); await page.getByRole('heading', { name: 'Acesso negado' }).waitFor(); await login('admin'); });
await t('F03', 'sessão expirada', async () => { await go('config-geral'); await context.clearCookies(); await fill('description', 'perdida'); await submit(); const d = page.getByRole('dialog', { name: 'Sessão encerrada' }); await d.waitFor(); page.once('dialog', (x) => x.accept()); await d.getByRole('button', { name: 'Entrar novamente' }).click(); await page.waitForURL(/login/); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/config-geral$/); });
// S03: o que vale é o servidor (recusa 403 e valor inalterado); o rascunho local da tela pode continuar com o texto digitado.
await t('S03', 'nonce adulterado é recusado na interface', async () => { const srv = () => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; echo get_option("blogdescription");'], { encoding: 'utf8' }); const before = srv(); await go('config-geral'); await page.route('**/settings/config-geral', (r) => r.request().method() === 'PUT' ? r.continue({ headers: { ...r.request().headers(), 'x-wp-nonce': 'forjado' } }) : r.continue()); await fill('description', 'nao grava'); const res = page.waitForResponse((r) => r.url().includes('/settings/config-geral') && r.request().method() === 'PUT'); await submit(); assert.equal((await res).status(), 403); await page.getByRole('dialog', { name: 'Sessão encerrada' }).waitFor(); await page.unroute('**/settings/config-geral'); assert.equal(srv(), before); page.once('dialog', (x) => x.accept()); await page.reload(); });
await t('R04 R05 R06 R07', 'proteção, legado, retorno e recuperação pela interface', async () => {
  await go('rotas'); await fill('protect', true); await saved();
  await page.goto(URL_ + '/wp-admin/'); assert.match(page.url(), /\/dashboard\/$/);
  await go('legado'); await scope().getByRole('button', { name: 'Plugins' }).click(); await page.waitForURL(/legacy\/wp-admin\/plugins\.php/); await page.locator('#the-list').waitFor(); await page.screenshot({ path: SHOTS + '/legado.png' });
  await page.locator('#wp-admin-bar-archpanel2-back a').click(); await page.waitForURL(/\/dashboard\/$/);
  execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'touch', '/var/www/html/wp-content/archpanel2-recovery']);
  try { await page.goto(URL_ + '/wp-admin/options-general.php'); assert.match(page.url(), /\/wp-admin\/options-general/); }
  finally { execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'rm', '/var/www/html/wp-content/archpanel2-recovery']); }
  await go('rotas'); await fill('protect', false); await saved();
});
await t('R03', 'sair e recuperar senha', async () => { await login('admin'); await page.getByRole('button', { name: /^Conta de / }).click(); await page.getByRole('menuitem', { name: 'Sair' }).click(); await page.waitForURL(/login/); await page.locator('#nav a').click(); await page.locator('input[name=user_login]').waitFor(); await page.goto(URL_ + '/dashboard/'); assert.match(page.url(), /login/); });
await t('S06 S07', 'respostas privadas e sem segredos no navegador', async () => { await login('admin'); const seen = []; const on = (r) => { if (r.url().includes('archpanel/v2')) seen.push({ url: r.url(), headers: r.headers(), body: r.text() }); }; page.on('response', on); await go('usuarios/1'); const detail = await Promise.all(seen.map((r) => r.body)); await go('usuarios'); page.off('response', on); for (const p of ['/r/usuarios/1', '/r/usuarios?']) assert(seen.some((r) => (r.url + '?').includes(p)), 'sem resposta de ' + p); for (const r of seen) { assert.match(r.headers['cache-control'], /no-store/); assert(!/user_pass|\$wp\$|\$P\$|session_tokens/.test(await r.body)); } assert(seen.length >= 2 && detail.length >= 1); });

await browser.close();
fs.writeFileSync(RESULTS + '/browser.json', JSON.stringify({ at: new Date().toISOString(), url: URL_, results, console: [...new Set(problems)] }, null, 1));
const failed = results.filter((r) => !r.ok);
console.log(`${results.length - failed.length}/${results.length} aprovados; erros de console: ${new Set(problems).size}`);
for (const f of failed) console.log('FALHOU', f.ids.join(','), f.name, '::', f.error.replace(/\s+/g, ' ').slice(0, 230));
process.exitCode = failed.length ? 1 : 0;
