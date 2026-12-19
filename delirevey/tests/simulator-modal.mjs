// Delirevey: erro do simulador de frete aparece no Modal API, nunca em alert() nativo (desktop e celular).
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const { chromium } = createRequire(process.env.PW_FROM || '/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/package.json')('@playwright/test');
const B = process.env.STORE || 'http://172.25.0.3', PRODUCT = process.env.PRODUCT || '/product/mm-simples/';
let fails = 0; const b = await chromium.launch();
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  try {
    const p = await (await b.newContext({ viewport: vp })).newPage(); let dialogs = 0; p.on('dialog', (d) => { dialogs++; d.dismiss(); });
    await p.route('**/admin-ajax.php', (r) => r.request().postData()?.includes('wc_shipping_simulator') ? r.fulfill({ status: 400, contentType: 'application/json', body: JSON.stringify({ success: false, error: 'O CEP informado não existe. Confira o número e tente novamente.' }) }) : r.continue());
    await p.goto(B + PRODUCT, { waitUntil: 'networkidle' });
    await p.evaluate(() => { const f = document.querySelector('form.variations_form'); f && f.querySelectorAll('select').forEach((s) => { const o = [...s.options].find((x) => x.value); s.value = o.value; jQuery(s).trigger('change'); }); });
    const sim = p.locator('#wc-shipping-sim'); const inp = sim.locator('input.input-postcode').first(); await inp.fill('99999-999'); await inp.press('Enter');
    const modal = p.locator('#delirevey-sim-error'); await modal.waitFor({ state: 'visible', timeout: 10000 });
    assert.match(await modal.innerText(), /O CEP informado não existe/); assert.equal(dialogs, 0, 'alert() nativo usado');
    const box = await modal.locator('.modal-api-body').boundingBox(); assert.ok(box && box.x >= 0 && box.x + box.width <= vp.width, 'modal fora da tela');
    console.log('ok  ', label);
  } catch (e) { fails++; console.log('FAIL', label, String(e.message).split('\n')[0].slice(0, 300)); }
}
await b.close(); process.exit(fails ? 1 : 0);
