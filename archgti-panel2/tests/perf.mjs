/* Q03: orçamento de desempenho (medido em laboratório local, não representa a hospedagem). */
import fs from 'node:fs';
import zlib from 'node:zlib';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { Client, env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire((process.env.PERF_PW_ROOT || ROOT) + '/web/package.json')('@playwright/test');
// Orçamentos aprovados pelo operador em 2026-12-18 (independentes; 240 é teto, não meta).
// Anteriormente: jsGzipKb 200 sobre o total distribuído (rc.40 media 237 e reprovava).
const budget = { entryGzipKb: 200, initialRouteGzipKb: 220, totalJsGzipKb: 240, cssGzipKb: 20, apiP95Ms: 1000, readyMs: 2500, requests: 8, queriesMax: 400 };
const ratchet = { totalJsGzipKb: [230, 220] }; // degraus futuros: informativos, medidos e reportados, não aplicados
const manifest = JSON.parse(fs.readFileSync(ROOT + '/dist/.vite/manifest.json'));
const files = [...new Set(Object.values(manifest).flatMap((m) => [m.file, ...(m.css || [])]))];
const gz = (ext) => files.filter((f) => f.endsWith(ext)).reduce((n, f) => n + zlib.gzipSync(fs.readFileSync(`${ROOT}/dist/${f}`)).length, 0) / 1024;
const api = await new Client().login('admin');
const routes = {};
const queries = {};
for (const route of ['/schema', '/r/produtos', '/r/pedidos', '/r/clientes', '/r/contatos', '/r/cupons', '/r/paginas', '/r/usuarios', '/r/automacoes', '/r/modelos', '/r/plugins', '/view/inicio', '/view/relatorio-vendas', '/view/relatorio-estoque', '/view/relatorio-clientes', '/view/desempenho-marketing', '/view/entregas', '/view/qualidade-do-catalogo', '/view/atualizacoes']) {
  const times = [];
  for (let i = 0; i < 20; i++) { const t = performance.now(); const r = await api.api(route); if (r.status !== 200) throw new Error(route + ' ' + r.status); queries[route] = Number(r.headers.get('x-lab-queries')); times.push(performance.now() - t); }
  routes[route] = Math.round(times.sort((a, b) => a - b)[18]);
}
const crypto = await import('node:crypto');
const gzFile = (f) => zlib.gzipSync(fs.readFileSync(`${ROOT}/dist/${f}`)).length / 1024;
const jsFiles = files.filter((f) => f.endsWith('.js'));
const entryFile = Object.values(manifest).find((m) => m.isEntry).file;
// Impressão digital exata do candidato medido: todos os arquivos do dist (exceto o manifesto do Vite) + versão do painel.
const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.name === '.vite' ? [] : e.isDirectory() ? walk(`${d}/${e.name}`) : [`${d}/${e.name}`]));
const fp = crypto.createHash('sha256');
for (const f of walk(ROOT + '/dist').sort()) fp.update(f.slice(ROOT.length) + '\0').update(fs.readFileSync(f));
const runtimeSha = execFileSync('python3', [ROOT + '/../.codex-work/cro-claude/deploy/release_gate.py', 'runtime', ROOT]).toString().trim(); // o mesmo hash que o G3 grava (src+assets+dist+arquivo principal)
const version = /Version:\s*(\S+)/.exec(fs.readFileSync(ROOT + '/archgti-panel2.php', 'utf8'))?.[1];
const browser = await chromium.launch();
const jsKb = (urls) => [...new Set(urls)].reduce((n, u) => { const f = decodeURIComponent(new URL(u).pathname).split('/dist/')[1]; return n + (f && jsFiles.includes(f) ? gzFile(f) : 0); }, 0);
const login = async (page) => { await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/); };
// Rotas de entrada suportadas (telas do SPA). Frio = contexto novo; quente = mesmo contexto, 2ª carga direta; navegação interna = clique/pushState na mesma sessão.
const entryRoutes = ['', 'produtos', 'pedidos', 'clientes', 'contatos', 'cupons', 'paginas', 'usuarios', 'automacoes', 'modelos', 'plugins', 'notificacoes', 'telas'];
const settle = async (page) => { await page.waitForLoadState('networkidle'); await page.waitForTimeout(400); };
const entryMeasure = {};
for (const r of entryRoutes) {
  const ctx = await browser.newContext(); const page = await ctx.newPage(); await login(page); await settle(page); // a tela pós-login termina de carregar antes de zerar o cache: senão seus chunks tardios contaminam a medição fria
  const cold = { js: [], net: 0 };
  const track = (bucket) => async (req) => { const u = req.url(); if (u.includes('/dist/') && u.includes('.js')) { bucket.js.push(u); bucket.net += Math.max(0, (await req.sizes().catch(() => ({ responseBodySize: 0 }))).responseBodySize); } };
  const cdp = await ctx.newCDPSession(page); await cdp.send('Network.clearBrowserCache');
  const coldH = track(cold); page.on('requestfinished', coldH); const t0 = performance.now(); await page.goto(`${URL_}/dashboard/${r}`); await settle(page); const coldMs = Math.round(performance.now() - t0); page.off('requestfinished', coldH);
  const warm = { js: [], net: 0 }; const warmH = track(warm);
  page.on('requestfinished', warmH); const t1 = performance.now(); await page.goto(`${URL_}/dashboard/${r}`); await settle(page); const warmMs = Math.round(performance.now() - t1); page.off('requestfinished', warmH);
  const finalPath = new URL(page.url()).pathname.replace(/^.*\/dashboard/, '') || '/'; const body = (await page.locator('body').innerText()).slice(0, 4000);
  const rendered = !/Tela não encontrada|Acesso negado|Interface não compilada|Erro/i.test(body) && body.trim().length > 40; // rota que cai em erro não pode contar como orçamento "leve"
  if (!rendered) { console.error(`rota ${r || '/'} não renderizou: ${body.slice(0, 120)}`); process.exitCode = 1; }
  entryMeasure[r || '/'] = { finalPath, rendered, coldJsKb: +jsKb(cold.js).toFixed(1), coldNetKb: +(cold.net / 1024).toFixed(1), coldMs, warmJsKb: +jsKb(warm.js).toFixed(1), warmNetKb: +(warm.net / 1024).toFixed(1), warmMs, files: cold.js.length };
  await ctx.close();
}
// Navegação interna: entra por '/', depois visita cada tela pelo menu (pushState) e soma o JS adiado carregado (frio) e relido (quente).
const internal = {};
{ const ctx = await browser.newContext(); const page = await ctx.newPage(); await login(page); const loaded = new Set();
  page.on('response', (res) => { const u = res.url(); if (u.includes('/dist/') && u.includes('.js')) loaded.add(u); });
  await page.goto(URL_ + '/dashboard/'); await settle(page); internal.afterEntryKb = +jsKb([...loaded]).toFixed(1);
  for (const r of entryRoutes.slice(1)) { await page.evaluate((to) => { history.pushState({}, '', `/dashboard/${to}`); dispatchEvent(new PopStateEvent('popstate')); }, r); await settle(page); }
  internal.afterAllScreensKb = +jsKb([...loaded]).toFixed(1); await ctx.close(); }
// Medição original (preservada): primeira visita direta a /produtos.
await api.api('/preferences', 'POST', { recent: [] }); // pior caso: a gravação adiada de "recentes" sempre acontece na visita medida
const page = await browser.newPage(); await login(page); await settle(page);
// Todas as requisições são registradas (tipo, método, URL); o limite usa o total, o caminho crítico (documento, CSS, JS, GET fetch/xhr) sai à parte.
const requestLog = []; page.on('request', (rq) => requestLog.push({ type: rq.resourceType(), method: rq.method(), url: rq.url().replace(URL_, '') }));
const start = performance.now(); await page.goto(URL_ + '/dashboard/produtos'); await page.locator('tbody tr').first().waitFor(); const readyMs = Math.round(performance.now() - start);
// Janela de observação COMPLETA: 7 s depois da tela pronta (maior que o adiamento de 4 s das gravações), contando TODAS as requisições, inclusive gravações adiadas.
await page.waitForTimeout(7000); await settle(page);
const requests = requestLog.length; // limite vigente: TODAS as requisições da primeira visita (definição original, sem filtro)
const criticalPathRequests = requestLog.filter((x) => ['document', 'stylesheet', 'script'].includes(x.type) || (['fetch', 'xhr'].includes(x.type) && x.method === 'GET')).length; // informativo
const initialRouteMax = Math.max(...Object.values(entryMeasure).map((m) => m.coldJsKb));
const measured = { entryGzipKb: +gzFile(entryFile).toFixed(1), initialRouteGzipKb: +initialRouteMax.toFixed(1), totalJsGzipKb: +jsFiles.reduce((n, f) => n + gzFile(f), 0).toFixed(1), cssGzipKb: Math.round(gz('.css')), apiP95Ms: Math.max(...Object.values(routes)), readyMs, requests, queriesMax: Math.max(...Object.values(queries)) };
await browser.close();
const checks = Object.fromEntries(Object.keys(budget).map((k) => [k, { limit: budget[k], measured: measured[k], ok: measured[k] <= budget[k], headroom: +(budget[k] - measured[k]).toFixed(1) }]));
const ok = Object.values(checks).every((c) => c.ok);
const next = Object.fromEntries(Object.entries(ratchet).map(([k, steps]) => [k, steps.map((t) => ({ target: t, wouldPass: measured[k] <= t }))]));
fs.writeFileSync(RESULTS + '/performance.json', JSON.stringify({ at: new Date().toISOString(), version, fingerprint: fp.digest('hex'), runtime_sha256: runtimeSha, budget, measured, checks, ratchetInformational: next, requestLog, criticalPathRequests, entryRoutes: entryMeasure, internalNavigation: internal, routesP95Ms: routes, routesQueries: queries, results: [{ ids: ['Q03'], name: 'orçamento de desempenho', ok }] }, null, 1));
console.log(ok ? 'desempenho ok' : 'FALHOU desempenho', JSON.stringify(checks));
process.exit(ok ? 0 : 1);
