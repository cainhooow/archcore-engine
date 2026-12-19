/* Auditoria de requisições do painel (laboratório): classifica cada requisição por tipo, iniciador, protocolo, cache e caminho crítico; frio vs quente.
   Só mede. Uso: LAB_ENV_FILE=… LAB_NAME=… node tests/request-audit.mjs [rota…] */
import fs from 'node:fs';
import { createRequire } from 'node:module';
import { env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const routes = process.argv.slice(2).length ? process.argv.slice(2) : ['produtos', 'pedidos', ''];
const browser = await chromium.launch();
async function capture(ctx, route, label) {
  const page = await ctx.newPage(); const cdp = await ctx.newCDPSession(page); await cdp.send('Network.enable');
  const rows = new Map(); const t0 = { v: null };
  cdp.on('Network.requestWillBeSent', (e) => { if (t0.v === null) t0.v = e.timestamp; rows.set(e.requestId, { url: e.request.url, method: e.request.method, type: e.type, initiator: e.initiator.type + (e.initiator.url ? ':' + e.initiator.url.split('/').pop() : ''), start: Math.round((e.timestamp - t0.v) * 1000), priority: e.request.initialPriority }); });
  cdp.on('Network.responseReceived', (e) => { const r = rows.get(e.requestId); if (!r) return; Object.assign(r, { status: e.response.status, protocol: e.response.protocol, fromDisk: e.response.fromDiskCache, mime: e.response.mimeType, cc: e.response.headers['cache-control'] || e.response.headers['Cache-Control'] || '', enc: e.response.headers['content-encoding'] || '' }); });
  cdp.on('Network.loadingFinished', (e) => { const r = rows.get(e.requestId); if (r) { r.bytes = e.encodedDataLength; r.end = Math.round((e.timestamp - t0.v) * 1000); } });
  const t = performance.now(); await page.goto(`${URL_}/dashboard/${route}`); await page.waitForLoadState('networkidle'); await page.waitForTimeout(400);
  const list = [...rows.values()].map((r) => ({ ...r, url: r.url.replace(URL_, ''), data: r.url.startsWith('data:') }));
  await page.close(); return { label, route: route || '/', wallMs: Math.round(performance.now() - t), requests: list };
}
const out = [];
for (const route of routes) {
  const ctx = await browser.newContext(); const lp = await ctx.newPage();
  await lp.goto(URL_ + '/dashboard/login/'); await lp.fill('#user_login', 'admin'); await lp.fill('#user_pass', env.LAB_PASS); await lp.locator('#wp-submit').click(); await lp.waitForURL(/dashboard\/$/); await lp.close();
  const cdp0 = await ctx.newCDPSession(await ctx.newPage()); await cdp0.send('Network.clearBrowserCache');
  out.push(await capture(ctx, route, 'frio')); out.push(await capture(ctx, route, 'quente'));
  await ctx.close();
}
await browser.close();
fs.writeFileSync(RESULTS + '/request-audit.json', JSON.stringify({ at: new Date().toISOString(), captures: out }, null, 1));
for (const c of out) { console.log(`\n== ${c.route} ${c.label}: ${c.requests.length} requisições, ${c.wallMs} ms`); for (const r of c.requests) console.log(String(r.start).padStart(5), String(r.end ?? '').padStart(5), r.type.padEnd(8), r.protocol || '-', r.status ?? '-', String(r.bytes ?? '').padStart(7), r.fromDisk ? 'disco' : '     ', r.initiator.slice(0, 28).padEnd(28), r.url.slice(0, 80)); }
