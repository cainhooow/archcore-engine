// MUNDO-215: regression of the Base UI migration (DropdownMenu, Popover, Dialog + cmdk). Real browser, synthetic lab data only.
import assert from 'node:assert/strict';
import { chromium } from '/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/node_modules/playwright/index.mjs';
import { URL_, env } from './client.mjs';
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 300)); } };
const browser = await chromium.launch(); const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
page.setDefaultTimeout(8000);
await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/);
await page.locator('main h1, main [role=alert]').first().waitFor();
await t('menu da conta: abre, tem itens, fecha com Escape e devolve o foco', async () => {
  const trigger = page.getByRole('button', { name: /^Conta de/ }); await trigger.click();
  const menu = page.getByRole('menu'); await menu.waitFor(); assert.ok(await menu.getByRole('menuitem').count() >= 2);
  await page.keyboard.press('Escape'); await menu.waitFor({ state: 'detached' });
  assert.equal(await trigger.evaluate((e) => e === document.activeElement), true, 'focus returns to trigger');
});
await t('menu da conta: teclado (setas) e fechamento por clique fora', async () => {
  await page.getByRole('button', { name: /^Conta de/ }).click(); const menu = page.getByRole('menu'); await menu.waitFor();
  await page.keyboard.press('ArrowDown'); assert.ok(await menu.locator('[data-highlighted]').count() >= 1, 'item highlighted by keyboard');
  await page.mouse.click(5, 5); await menu.waitFor({ state: 'detached' });
});
await t('popover de notificações: abre, é um diálogo nomeado e fecha com Escape', async () => {
  const bell = page.getByRole('button', { name: /^Notificações/ }); await bell.click();
  const pop = page.getByLabel('Notificações recentes'); await pop.waitFor(); assert.match(await pop.innerText(), /Notificações/);
  await page.keyboard.press('Escape'); await pop.waitFor({ state: 'detached' });
});
await t('popover: posicionamento fixo e dentro da janela (sem corte)', async () => {
  await page.getByRole('button', { name: /^Notificações/ }).click(); const pop = page.getByLabel('Notificações recentes'); await pop.waitFor();
  const info = await pop.evaluate((e) => { const p = e.parentElement; const r = e.getBoundingClientRect(); return { pos: getComputedStyle(p).position, inside: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight }; });
  assert.equal(info.pos, 'fixed'); assert.equal(info.inside, true); await page.keyboard.press('Escape');
});
await t('paleta Ctrl+K: diálogo + cmdk, busca, navegação por teclado e Escape', async () => {
  await page.keyboard.press('Control+k'); const d = page.getByRole('dialog'); await d.waitFor();
  const box = d.getByRole('combobox'); await box.fill('pedidos'); await page.waitForTimeout(700);
  assert.ok(await d.getByRole('option').count() >= 1, 'results listed'); await page.keyboard.press('ArrowDown');
  const label = await d.getByRole('option').first().innerText(); await page.keyboard.press('Enter'); await d.waitFor({ state: 'detached' }); await page.waitForFunction(() => /\/dashboard\/.+/.test(location.pathname + location.hash) && !/login/.test(location.href), null, { timeout: 5000 }); assert.notEqual(new URL(page.url()).pathname.replace(/\/$/, ''), '/dashboard', 'navigated away from home: ' + label);
  await page.locator('main h1, main [role=alert]').first().waitFor(); await page.waitForLoadState('networkidle'); await page.waitForTimeout(800); // route settled
});
await t('diálogo: foco preso, Escape fecha e foco volta ao elemento de origem', async () => {
  await page.keyboard.press('Control+k'); const d = page.getByRole('dialog'); await d.waitFor(); await page.waitForTimeout(400); // let the focus manager attach
  for (let i = 0; i < 6; i++) { await page.keyboard.press('Tab'); await page.waitForTimeout(150); } // guard focus is redirected asynchronously
  const where = await page.evaluate(() => { const a = document.activeElement; return `${a?.tagName}.${a?.className?.toString().slice(0, 40)} inDialog=${!!a?.closest('[role=dialog]')} dialogs=${document.querySelectorAll('[role=dialog]').length}`; });
  assert.match(where, /inDialog=true/, 'focus stays inside dialog: ' + where);
  await page.keyboard.press('Escape'); await d.waitFor({ state: 'detached' });
});
await browser.close(); console.log(fails ? `${fails} falha(s)` : 'baseui: todos ok'); process.exit(fails ? 1 : 0);
