// mundo-m-header: clique REAL em sugestão do autocomplete navega ao produto e envia mm:search-select -> /agce/v1/journey/click (desktop e celular).
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const { chromium } = createRequire(process.env.PW_FROM || '/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/package.json')('@playwright/test');
const B = process.env.STORE || 'http://172.25.0.3', PAGE = process.env.HEADER_PAGE || '/lab-header/', TERM = process.env.TERM_Q || 'camiseta';
let fails = 0; const b = await chromium.launch();
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  try {
    const ctx = await b.newContext({ viewport: vp }); const host = new URL(B).hostname;
    if (!process.env.NO_CONSENT) await ctx.addCookies([{ name: 'agco_consent', value: 'v1.1000.' + Math.floor(Date.now() / 1000), domain: host, path: '/' }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
    await p.goto(B + PAGE, { waitUntil: 'networkidle' });
    await p.locator('[id="open-search-btn"]').filter({ visible: true }).first().click();
    const input = p.locator('#search-input:visible').first(); await input.waitFor({ state: 'visible' }); await input.fill(TERM);
    const item = p.locator('.search-result-item').first(); await item.waitFor({ state: 'visible', timeout: 10000 });
    const click = p.waitForRequest((r) => r.url().includes('/agce/v1/journey/click') && r.method() === 'POST', { timeout: 10000 }).catch(() => null);
    await Promise.all([p.waitForURL((u) => u.pathname !== PAGE, { timeout: 15000 }), item.click()]);
    const req = await click; assert.ok(req, 'sem POST de clique de sugestão');
    const body = JSON.parse(req.postData() || '{}'); assert.equal(body.src, 'suggest'); assert.equal(body.q, TERM);
    assert.ok(new URL(body.url).origin === new URL(B).origin, 'URL de outro host');
    assert.equal(errs.length, 0, 'erro JS: ' + errs[0]);
    console.log('ok  ', label, new URL(p.url()).pathname);
  } catch (e) { fails++; console.log('FAIL', label, String(e.message).split('\n')[0].slice(0, 300)); }
}
await b.close(); process.exit(fails ? 1 : 0);
