/* Medição por rota, fria e quente (laboratório). Só mede: não aplica orçamento (o vigente continua em perf.mjs). */
import fs from 'node:fs';
import zlib from 'node:zlib';
import { createRequire } from 'node:module';
import { env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const sizes = new Map();
const gz = (url) => {
  const name = new URL(url).pathname.split('/dist/')[1];
  if (!name || !name.endsWith('.js')) return 0;
  if (!sizes.has(name)) sizes.set(name, zlib.gzipSync(fs.readFileSync(`${ROOT}/dist/${name}`)).length);
  return sizes.get(name);
};
const ROUTES = ['', 'produtos', 'pedidos', 'clientes'];
const browser = await chromium.launch();
const login = await browser.newContext();
const lp = await login.newPage();
await lp.goto(URL_ + '/dashboard/login/'); await lp.fill('#user_login', 'admin'); await lp.fill('#user_pass', env.LAB_PASS); await lp.locator('#wp-submit').click(); await lp.waitForURL(/dashboard\/$/);
const storageState = await login.storageState(); await login.close();
const rows = [];
async function visit(page, route, load) {
  let js = 0, requests = 0, network = 0;
  const onDone = async (r) => { requests++; if (/\/dist\/.*\.js/.test(r.url())) { js += gz(r.url()); network += Math.max(0, (await r.sizes()).responseBodySize); } };
  page.on('requestfinished', onDone);
  const t = performance.now();
  await load();
  await page.locator('h1, h2, tbody tr').first().waitFor();
  const readyMs = Math.round(performance.now() - t);
  await page.waitForLoadState('networkidle');
  page.off('requestfinished', onDone);
  return { jsGzipKb: +(js / 1024).toFixed(1), jsNetworkKb: +(network / 1024).toFixed(1), requests, readyMs };
}
for (const route of ROUTES) {
  const cold = [], warm = [];
  for (let i = 0; i < 3; i++) {
    const ctx = await browser.newContext({ storageState }); const page = await ctx.newPage();
    cold.push(await visit(page, route, () => page.goto(`${URL_}/dashboard/${route}`)));
    warm.push(await visit(page, route, () => page.reload()));
    await ctx.close();
  }
  const median = (a) => a.sort((x, y) => x.readyMs - y.readyMs)[1];
  rows.push({ route: '/' + route, cold: median(cold), warm: median(warm) });
  console.log('/' + route, 'fria', JSON.stringify(rows.at(-1).cold), 'quente', JSON.stringify(rows.at(-1).warm));
}
await browser.close();
fs.writeFileSync(RESULTS + '/performance-routes.json', JSON.stringify({ at: new Date().toISOString(), runs: 3, rows }, null, 1));
