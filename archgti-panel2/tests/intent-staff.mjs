// MUNDO-238 · login da equipe: comportamento da preparação por intenção (sem rede privada antes do login) e medição A/B.
// Uso: LAB_URL=http://ip LAB_PASS=... LAB_NAME=container-prefix [MODE=behavior|ab] [N=30] node tests/intent-staff.mjs
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
const { chromium } = createRequire(new URL('../web/package.json', import.meta.url))('@playwright/test');
const { LAB_URL: base, LAB_PASS: pass, LAB_NAME: lab, MODE = 'behavior', N = '30', TYPE_MS = '1500', PROFILES = 'desktop,mobile' } = process.env;
const flag = (v) => execFileSync('docker', ['exec', '-u', 'www-data', `${lab}-web`, 'php', '-r', `require "/var/www/html/wp-load.php"; update_option("archpanel2_intent_prefetch","${v}");`]);
const target = (r = '/dashboard/') => `${base}/wp-login.php?redirect_to=${encodeURIComponent(base + r)}`;
const b = await chromium.launch(); let n = 0, fail = 0;
const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' :: ' + extra)); };
const isDist = (u) => /\/archgti-panel2\/dist\/assets\/[\w.-]+\.(js|css)$/.test(new URL(u).pathname);
const isPrivate = (u) => { const p = new URL(u); return /\/wp-json\/|admin-ajax|\/dashboard\/(?!login)|rest_route/.test(p.pathname + p.search); };
async function fresh(opts = {}) { const ctx = await b.newContext(opts); const page = await ctx.newPage(); const reqs = []; page.on('request', (r) => reqs.push({ u: r.url(), m: r.method(), t: Date.now(), body: r.postData() || '' })); return { ctx, page, reqs }; }
async function throttle(page, mobile) { const c = await page.context().newCDPSession(page); await c.send('Network.enable'); await c.send('Network.emulateNetworkConditions', mobile ? { offline: false, latency: 150, downloadThroughput: 1.6e6 / 8, uploadThroughput: 750e3 / 8 } : { offline: false, latency: 40, downloadThroughput: 20e6 / 8, uploadThroughput: 10e6 / 8 }); if (mobile) await c.send('Emulation.setCPUThrottlingRate', { rate: 4 }); }
async function submitToUsable(page, mobile) {
  await page.goto(target()); await page.locator('#user_login').click(); await page.waitForTimeout(Number(TYPE_MS)); // tempo de digitar
  await page.locator('#user_login').fill('admin'); await page.locator('#user_pass').fill(pass);
  const t0 = Date.now(); await Promise.all([page.waitForURL(/\/dashboard\/(?!login)/), page.locator('#wp-submit').click()]);
  await page.waitForFunction(() => { const r = document.querySelector('#root'); return r && r.children.length && r.innerText.trim().length > 20; }, null, { timeout: 60000 }); return Date.now() - t0;
}
if (MODE === 'behavior') {
  flag('1');
  { const { ctx, page, reqs } = await fresh(); await page.goto(target()); await page.waitForLoadState('networkidle');
    await page.waitForTimeout(800); ck('parado (com o foco automático do WordPress): estado idle, nenhum arquivo do painel pedido', (await page.evaluate(() => window.__apIntent.state)) === 'idle' && !reqs.some((r) => isDist(r.u)));
    const before = reqs.length; await page.locator('#user_login').click(); await page.waitForFunction(() => window.__apIntent.state === 'ready', null, { timeout: 5000 }); await page.waitForLoadState('networkidle');
    const pre = reqs.slice(before); ck('foco: estado ready e só arquivos públicos versionados do painel', pre.length > 0 && pre.every((r) => isDist(r.u) && r.m === 'GET'), pre.map((r) => r.u).join(' '));
    ck('foco: nenhuma requisição privada, com corpo ou com dado digitado', !reqs.some((r) => isPrivate(r.u) || r.body));
    await page.locator('#user_login').pressSequentially('admin', { delay: 40 }); await page.locator('#user_pass').pressSequentially('segredo-de-teste-x', { delay: 40 }); await page.waitForTimeout(400);
    const typed = reqs.length; await page.waitForTimeout(500); ck('digitar não gera rede nem leva o conteúdo digitado', reqs.length === typed && !reqs.some((r) => r.u.includes('segredo-de-teste') || r.body.includes('segredo-de-teste')));
    await ctx.close(); }
  { const { ctx, page, reqs } = await fresh(); await page.goto(target('/my-account/')); ck('destino que não é o painel: nada é preparado', (await page.evaluate(() => !!window.__apIntent)) === false && (await page.locator('#ap-intent-files').count()) === 0); await page.locator('#user_login').click(); await page.waitForTimeout(500); ck('destino que não é o painel: nenhum arquivo do painel pedido', !reqs.some((r) => isDist(r.u))); await ctx.close(); }
  { const { ctx, page } = await fresh(); await page.goto(`${base}/wp-login.php?redirect_to=${encodeURIComponent('https://outro.exemplo/dashboard/')}`); ck('redirecionamento para outro domínio: nada é preparado', (await page.locator('#ap-intent-files').count()) === 0); await ctx.close(); }
  { const { ctx, page, reqs } = await fresh(); await page.addInitScript(() => Object.defineProperty(navigator, 'connection', { value: { saveData: true, effectiveType: '4g' } })); await page.goto(target()); await page.locator('#user_login').click(); await page.waitForTimeout(500);
    ck('economia de dados: estado skipped, nenhum arquivo pedido', (await page.evaluate(() => window.__apIntent.state)) === 'skipped' && !reqs.some((r) => isDist(r.u))); await ctx.close(); }
  { const { ctx, page, reqs } = await fresh(); await page.goto(target()); await page.evaluate(() => { Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' }); }); await page.locator('#user_login').click(); await page.waitForTimeout(500);
    ck('aba em segundo plano: nada é preparado', !reqs.some((r) => isDist(r.u))); await ctx.close(); }
  { const { ctx, page, reqs } = await fresh(); await page.goto(target()); await page.locator('#user_login').fill('admin'); await page.locator('#user_pass').fill('senha-errada-x'); await page.locator('#wp-submit').click(); await page.waitForLoadState('networkidle');
    ck('senha errada: continua na tela de entrada com erro e sem sessão', (await page.locator('#login_error').count()) === 1 && !(await ctx.cookies()).some((c) => c.name.startsWith('wordpress_logged_in')) && !reqs.some((r) => isPrivate(r.u) && !r.u.includes('wp-login'))); await ctx.close(); }
  { const { ctx, page, reqs } = await fresh(); await page.goto(target()); await page.locator('#user_pass').click(); await page.waitForFunction(() => window.__apIntent.state === 'ready'); const prepared = reqs.filter((r) => isDist(r.u)).map((r) => r.u);
    await page.locator('#user_login').fill('admin'); await page.locator('#user_pass').fill(pass); await Promise.all([page.waitForURL(/\/dashboard\/(?!login)/), page.locator('#wp-submit').click()]); await page.waitForLoadState('networkidle');
    const entries = await page.evaluate(() => performance.getEntriesByType('resource').filter((e) => /archgti-panel2\/dist\/assets\//.test(e.name)).map((e) => ({ n: e.name, size: e.transferSize })));
    ck('depois do login: o painel abre e usa os arquivos já preparados (sem baixar de novo)', page.url().includes('/dashboard/') && entries.length > 0 && entries.filter((e) => prepared.includes(e.n)).every((e) => e.size === 0), JSON.stringify(entries.slice(0, 5))); await ctx.close(); }
  flag('0');
  { const { ctx, page, reqs } = await fresh(); await page.goto(target()); ck('chave de desligamento: sem o módulo e sem arquivos pedidos', (await page.locator('#ap-intent-files').count()) === 0 && !reqs.some((r) => isDist(r.u))); await page.locator('#user_login').click(); await page.waitForTimeout(400); ck('chave de desligamento: clique não prepara nada', !reqs.some((r) => isDist(r.u))); await ctx.close(); }
  flag('1');
  console.log(`\n${n} verificações, ${fail} falhas`);
} else {
  const out = {};
  for (const [profile, mobile] of [['desktop', false], ['mobile', true]].filter(([p]) => PROFILES.split(',').includes(p))) for (const v of ['0', '1']) {
    flag(v); const xs = [];
    for (let i = 0; i < Number(N); i++) { const { ctx, page } = await fresh(mobile ? { viewport: { width: 390, height: 800 }, isMobile: true } : {}); await throttle(page, mobile); try { xs.push(await submitToUsable(page, mobile)); } finally { await ctx.close(); } }
    xs.sort((a, c) => a - c); const q = (p) => xs[Math.min(xs.length - 1, Math.floor(p * xs.length))]; out[`${profile}-${v === '1' ? 'com' : 'sem'}-digitando-${TYPE_MS}ms`] = { n: xs.length, p50: q(0.5), p95: q(0.95), min: xs[0], max: xs[xs.length - 1], mean: Math.round(xs.reduce((a, c) => a + c, 0) / xs.length) };
  }
  flag('1'); console.log(JSON.stringify(out, null, 1));
}
await b.close(); process.exit(fail ? 1 : 0);
