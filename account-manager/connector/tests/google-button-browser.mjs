// Round 9: botão do Google no navegador, estados do desafio. LAB_URL=http://<lab> SHOTS=<dir>
import { createRequire } from 'node:module';
const { chromium, webkit } = createRequire(new URL('../../../archgti-panel2/web/package.json', import.meta.url))('@playwright/test');
const { LAB_URL: base, SHOTS } = process.env;
if (!/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base || '')) { console.error('FAIL somente laboratório'); process.exit(1); }
let n = 0, fail = 0;
const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' ' + extra)); };
// Simulação do api.js: o campo só recebe valor quando o teste libera (window.__release) e perde ao expirar (window.__expire).
const STUB = `(()=>{let n=0;const els={};
const val=(o)=>'ok-'+o.action+'-'+Date.now()+'-'+(++n);
window.__release=()=>{for(const id in els){const {el,o}=els[id];el.querySelector('input').value=val(o);o.callback&&o.callback()}};
window.__expire=()=>{for(const id in els){const {el,o}=els[id];el.querySelector('input').value='';o['expired-callback']&&o['expired-callback']()}};
window.__fail=()=>{for(const id in els){const {el,o}=els[id];o['error-callback']&&o['error-callback']()}};
window.turnstile={render(el,o){const id='w'+(++n);els[id]={el,o};el.innerHTML='<input type="hidden" name="cf-turnstile-response" value="">';return id},reset(id){if(els[id]){els[id].el.querySelector('input').value=''}}};
window.agTurnstileReady&&window.agTurnstileReady();})();`;
for (const [engineName, engine] of [['chromium', chromium], ['webkit', webkit]]) {
  const browser = await engine.launch();
  for (const [size, viewport] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 375, height: 800 }]]) {
    const tag = `${engineName} ${size}`;
    const ctx = await browser.newContext({ viewport, locale: 'pt-BR', hasTouch: size === 'mobile' });
    await ctx.route('**/challenges.cloudflare.com/**', (r) => r.fulfill({ contentType: 'application/javascript', body: STUB }));
    const p = await ctx.newPage();
    const starts = [];
    await ctx.route('**/?mm-google=start*', (r) => { starts.push(r.request().postData() || ''); r.fulfill({ status: 200, contentType: 'text/html', body: 'ok' }); });
    await p.goto(base + '/my-account/', { waitUntil: 'networkidle' });
    const btn = p.locator('.mm-gbtn').filter({ visible: true }).first();
    ck(`${tag}: botão visível e bloqueado com o desafio pendente`, (await btn.getAttribute('aria-disabled')) === 'true' && (await btn.getAttribute('data-ag-locked')) !== null);
    const box1 = await btn.boundingBox();
    await btn.click({ force: true, noWaitAfter: true }); await btn.focus(); await p.keyboard.press('Enter'); await p.keyboard.press('Space');
    ck(`${tag}: clique, Enter e Espaço não enviam nada enquanto pendente`, starts.length === 0, `(${starts.length})`);
    await p.screenshot({ path: `${SHOTS}/google-${tag.replace(' ', '-')}-pendente.png`, fullPage: true });
    await p.evaluate(() => window.__release());
    ck(`${tag}: com o desafio pronto o botão é liberado`, (await btn.getAttribute('aria-disabled')) === null && (await btn.getAttribute('data-ag-locked')) === null);
    const box2 = await btn.boundingBox();
    ck(`${tag}: liberar não muda o tamanho nem a posição do botão (sem salto)`, box1 && box2 && Math.abs(box1.y - box2.y) <= 1 && Math.abs(box1.height - box2.height) <= 1, JSON.stringify([box1, box2]));
    await p.evaluate(() => window.__expire());
    ck(`${tag}: ao expirar o botão volta a bloquear na hora`, (await btn.getAttribute('aria-disabled')) === 'true');
    await p.evaluate(() => window.__release());
    if (size === 'mobile') await btn.tap({ noWaitAfter: true }).catch(() => {}); else await btn.click({ noWaitAfter: true });
    await btn.click({ force: true, noWaitAfter: true }).catch(() => {});
    await p.waitForTimeout(600);
    ck(`${tag}: toque/clique duplo envia uma só vez`, starts.length === 1, `(${starts.length})`);
    ck(`${tag}: o envio leva a resposta do desafio da ação google e o propósito`, /cf-turnstile-response=ok-google-/.test(starts[0] || '') && /purpose=login/.test(starts[0] || ''), starts[0]);
    await ctx.close();
    // falha do provedor
    const c2 = await browser.newContext({ viewport, locale: 'pt-BR' });
    await c2.route('**/challenges.cloudflare.com/**', (r) => r.abort());
    const q = await c2.newPage(); await q.goto(base + '/my-account/', { waitUntil: 'networkidle' });
    const b2 = q.locator('.mm-gbtn').filter({ visible: true }).first();
    ck(`${tag}: sem acesso ao Cloudflare o botão continua bloqueado e há aviso acessível`, (await b2.getAttribute('aria-disabled')) === 'true' && (await q.locator('.mm-gwrap .ag-turnstile-msg[role=status]').first().textContent()).includes('Não foi possível carregar'));
    await c2.close();
  }
  await browser.close();
}
console.log(`\n${n} verificações, ${fail} falhas`); process.exit(fail ? 1 : 0);
