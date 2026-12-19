// CE: clique REAL e Enter numa sugestão do autocomplete da vitrine (Core .ac-search) enviam o clique atribuído (desktop e celular).
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const { chromium } = createRequire(process.env.PW_FROM || '/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/package.json')('@playwright/test');
const B = process.env.STORE || 'http://172.25.0.3', TERM = process.env.TERM_Q || 'camiseta';
let fails = 0; const b = await chromium.launch();
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  for (const mode of ['click', 'enter']) {
    try {
      const ctx = await b.newContext({ viewport: vp }); const host = new URL(B).hostname;
      if (!process.env.NO_CONSENT) await ctx.addCookies([{ name: 'agco_consent', value: 'v1.1000.' + Math.floor(Date.now() / 1000), domain: host, path: '/' }]);
      const p = await ctx.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
      await p.goto(B + '/', { waitUntil: 'networkidle' });
      const input = p.locator('[data-ac-search] input[type=search]:visible').first(); await input.fill(TERM);
      const item = p.locator('.ac-search__out a[role=option]').first(); await item.waitFor({ state: 'visible', timeout: 10000 });
      const href = await item.getAttribute('href');
      const req = p.waitForRequest((r) => r.url().includes('/agce/v1/journey/click') && r.method() === 'POST', { timeout: 10000 }).catch(() => null);
      if (mode === 'click') await Promise.all([p.waitForURL((u) => u.href !== B + '/', { timeout: 15000 }), item.click()]);
      else { await input.press('ArrowDown'); await Promise.all([p.waitForURL((u) => u.href !== B + '/', { timeout: 15000 }), input.press('Enter')]); }
      const r = await req; assert.ok(r, 'sem POST de clique'); const body = JSON.parse(r.postData() || '{}');
      assert.equal(body.src, 'suggest'); assert.equal(body.q, TERM); assert.equal(body.url, href); assert.equal(errs.length, 0, 'erro JS: ' + errs[0]);
      console.log('ok  ', label, mode, new URL(p.url()).pathname);
    } catch (e) { fails++; console.log('FAIL', label, mode, String(e.message).split('\n')[0].slice(0, 300)); }
  }
}
await b.close(); process.exit(fails ? 1 : 0);
