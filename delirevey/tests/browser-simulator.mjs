// Delirevey: bairro no simulador de frete da página de produto, em navegador real (desktop e celular).
// Laboratório: regra de CEP 11900000-11999999 com bairros Centro/Jardim Ribeira; simulador ativo na página do produto.
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const { chromium } = createRequire(process.env.PW_FROM || '/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/package.json')('@playwright/test');
const B = process.env.STORE || 'http://172.25.0.3', PRODUCT = process.env.PRODUCT || '/product/mm-simples/';
let fails = 0; const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n')[0].slice(0, 300)); } };
const b = await chromium.launch();
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  await step(`${label}: sem bairro pede o bairro; com bairro mostra a entrega da loja; trocar de bairro atualiza`, async () => {
    const p = await (await b.newContext({ viewport: vp })).newPage(); p.setDefaultTimeout(15000);
    await p.goto(B + PRODUCT, { waitUntil: 'networkidle' });
    await p.evaluate(() => { const f = document.querySelector('form.variations_form'); f && f.querySelectorAll('select').forEach((s) => { const o = [...s.options].find((x) => x.value); s.value = o.value; window.jQuery(s).trigger('change'); }); });
    await p.waitForTimeout(1500);
    const sim = p.locator('#wc-shipping-sim');
    await sim.locator('input:visible').first().fill('11900-000'); await sim.locator('button:visible').first().click();
    await sim.locator('.delirevey-bairro').waitFor();
    assert.match(await sim.innerText(), /digite seu bairro/);
    await sim.locator('.delirevey-bairro input').fill('Centro'); await sim.locator('.delirevey-bairro button').click();
    await sim.getByText(/Entrega local · Centro/).waitFor();
    assert.match(await sim.innerText(), /Entrega calculada para o seu bairro/);
    await sim.locator('.delirevey-bairro input').fill('Jardim Ribeira'); await sim.locator('.delirevey-bairro button').click();
    await sim.getByText(/Entrega local · Jardim Ribeira/).waitFor();
    const ov = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); assert.ok(ov <= 1, 'overflow ' + ov);
  });
  await step(`${label}: bairro desconhecido avisa em vez de ficar mudo`, async () => {
    const p = await (await b.newContext({ viewport: vp })).newPage(); p.setDefaultTimeout(15000);
    await p.goto(B + PRODUCT, { waitUntil: 'networkidle' });
    await p.evaluate(() => { const f = document.querySelector('form.variations_form'); f && f.querySelectorAll('select').forEach((s) => { const o = [...s.options].find((x) => x.value); s.value = o.value; window.jQuery(s).trigger('change'); }); });
    await p.waitForTimeout(1500);
    const sim = p.locator('#wc-shipping-sim');
    await sim.locator('input:visible').first().fill('11900-000'); await sim.locator('button:visible').first().click();
    await sim.locator('.delirevey-bairro').waitFor();
    await sim.locator('.delirevey-bairro input').fill('Bairro Que Nao Existe'); await sim.locator('.delirevey-bairro button').click();
    await sim.getByText(/Não encontramos esse bairro/).waitFor();
  });
}
await b.close(); console.log(fails ? `\n${fails} falha(s)` : '\ntudo ok'); process.exit(fails ? 1 : 0);
