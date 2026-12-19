// Fluxo real no navegador: horários (uma linha por dia), calendário/modal, botões do detalhe. Dados sintéticos no laboratório.
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { env, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const OUT = process.env.OUT || '/tmp/claude-1000/ux'; fs.mkdirSync(OUT, { recursive: true });
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', process.env.LAB_NAME + '-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
for (const m of ['tracking', 'own-delivery', 'agenda', 'pickup-scheduling']) wp(`$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["${m}"]=["on"=>true]; update_option("archpanel2_modules",$o);`);
const today = wp('echo wp_date("Y-m-d");');
const oid = wp(`$o=wc_create_order(); $o->set_status("processing"); $o->set_shipping_first_name("Ana"); $i=new WC_Order_Item_Shipping(); $i->set_method_id("motorista"); $o->add_item($i); $o->save(); $o->update_meta_data("_ag_deliv_date","${today}"); $o->save(); echo $o->get_id();`);
const browser = await chromium.launch(); let fails = 0;
const step = async (name, fn) => { try { await fn(); console.log('ok  ', name); } catch (e) { fails++; console.log('FAIL', name, String(e.message).split('\n').slice(0, 6).join(' | ').slice(0, 700)); } };
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  const ctx = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const page = await ctx.newPage(); page.setDefaultTimeout(9000);
  await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/\/dashboard\/$/);
  await step(`${label}: horários em uma linha por dia, liga/desliga, salva e persiste`, async () => {
    await page.goto(URL_ + '/dashboard/config-horarios'); await page.locator('[data-field="days"] fieldset').first().waitFor();
    assert.equal(await page.locator('[data-field="days"] fieldset').count(), 7);
    const rows = page.locator('[data-field="days"] fieldset'); const h = (await rows.nth(0).boundingBox()).height;
    if (label === 'desktop') assert.ok(h < 90, 'linha alta demais: ' + h);
    const sun = rows.nth(6); const sw = sun.getByRole('switch'); if (await sw.isChecked()) await sw.click();
    const tue = rows.nth(1); if (!(await tue.getByRole('switch').isChecked())) await tue.getByRole('switch').click();
    const cur = await tue.locator('[data-field="open"] select').inputValue(); const want = cur === '08:30' ? '08:00' : '08:30'; await tue.locator('[data-field="open"] select').selectOption(want); await tue.locator('[data-field="close"] select').selectOption('17:30');
    await page.screenshot({ path: `${OUT}/horarios-${label}.png`, fullPage: true });
    await page.getByRole('button', { name: 'Salvar' }).click(); await page.locator('[role=status]').filter({ hasText: /salv/i }).first().waitFor();
    await page.reload(); await page.locator('[data-field="days"] fieldset').first().waitFor();
    assert.equal(await page.locator('[data-field="days"] fieldset').nth(1).locator('[data-field="open"] select').inputValue(), want);
    assert.equal(await page.locator('[data-field="days"] fieldset').nth(6).getByRole('switch').isChecked(), false);
  });
  await step(`${label}: horário inválido mostra erro e não salva`, async () => {
    const mon = page.locator('[data-field="days"] fieldset').nth(0); if (!(await mon.getByRole('switch').isChecked())) await mon.getByRole('switch').click();
    await mon.locator('[data-field="open"] select').selectOption('18:00'); await mon.locator('[data-field="close"] select').selectOption('09:00');
    await page.getByRole('button', { name: 'Salvar' }).click(); await page.locator('[role=alert]').filter({ hasText: /depois da entrada/ }).first().waitFor();
  });
  await step(`${label}: Visão geral → dia → evento → voltar → Abrir pedido`, async () => {
    await page.goto(URL_ + '/dashboard/'); await page.locator('[aria-label="Minha agenda"]').waitFor();
    await page.locator(`[role=gridcell][aria-label*="${today.slice(8)}/"]`).first().click();
    const dlg = page.locator('dialog[open]'); await dlg.waitFor(); await page.screenshot({ path: `${OUT}/modal-dia-${label}.png` });
    await dlg.locator('ul button').first().click(); await dlg.getByText('Voltar para').waitFor(); await page.screenshot({ path: `${OUT}/modal-evento-${label}.png` });
    await dlg.getByText('Voltar para').click(); await dlg.locator('ul button').first().waitFor();
    await dlg.locator('ul button').first().click(); await dlg.getByRole('link', { name: 'Abrir e gerenciar' }).click();
    await page.locator('main h1').waitFor(); assert.match(page.url(), /\/dashboard\/agenda\/d-\d+/);
  });
  await step(`${label}: detalhe da agenda → Abrir pedido e Abrir entrega navegam`, async () => {
    await page.goto(URL_ + `/dashboard/agenda/d-${oid}`); await page.locator('main h1').waitFor();
    await page.getByRole('link', { name: /Abrir pedido/ }).click(); await page.waitForURL(new RegExp(`/dashboard/pedidos/${oid}$`)); await page.locator('main h1').waitFor();
    await page.goBack(); await page.getByRole('link', { name: /Abrir entrega/ }).click(); await page.waitForURL(new RegExp(`/dashboard/entregas-loja/${oid}$`)); await page.locator('main h1').waitFor();
    await page.screenshot({ path: `${OUT}/detalhe-entrega-${label}.png` });
  });
  await ctx.close();
}
await browser.close(); wp(`wc_get_order(${oid})->delete(true);`);
console.log(fails ? `${fails} falha(s)` : 'todos ok'); process.exit(fails ? 1 : 0);
