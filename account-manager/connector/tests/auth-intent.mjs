// MUNDO-238 (cliente): preparação da conexão com o Google só com gesto real. LAB_URL=http://<lab>
import { createRequire } from 'node:module';
const { chromium } = createRequire(new URL('../../../archgti-panel2/web/package.json', import.meta.url))('@playwright/test');
const base = process.env.LAB_URL;
if (!/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base || '')) { console.error('FAIL somente laboratório'); process.exit(1); }
let n = 0, fail = 0;
const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' ' + extra)); };
const PENDING = `window.turnstile={render(el,o){el.innerHTML='<input type="hidden" name="'+(o['response-field-name']||'cf-turnstile-response')+'" value="">';return 'w'},reset(){}};window.agTurnstileReady&&window.agTurnstileReady();`;
const hints = (p) => p.locator('link[rel=preconnect][href*="accounts.google.com"]').count();
const browser = await chromium.launch();
const open = async (init) => {
    const c = await browser.newContext({ locale: 'pt-BR', viewport: { width: 1200, height: 900 } });
    if (init) await c.addInitScript(init);
    await c.route('**/challenges.cloudflare.com/**', (r) => r.fulfill({ contentType: 'application/javascript', body: PENDING }));
    const p = await c.newPage(); const requests = [];
    p.on('request', (r) => requests.push(r.url()));
    await p.goto(base + '/my-account/', { waitUntil: 'networkidle' });
    return [c, p, requests];
};
let [c, p, req] = await open();
ck('ocioso: nenhuma conexão com o Google preparada', (await hints(p)) === 0);
ck('ocioso: nenhuma requisição ao servidor do OAuth', !req.some((u) => u.includes('mm-google=')));
await p.locator('#username').focus();
await p.keyboard.type('cliente');
ck('digitar no formulário não prepara nada (campo nunca é lido)', (await hints(p)) === 0);
await p.locator('.mm-gbtn').filter({ visible: true }).first().hover();
ck('mouse sobre o botão do Google prepara a conexão (uma vez)', (await hints(p)) === 1);
await p.locator('.mm-gbtn').filter({ visible: true }).first().hover();
ck('repetir o gesto não duplica', (await hints(p)) === 1);
ck('preparar a conexão não inicia o OAuth', !req.some((u) => u.includes('mm-google=')));
await c.close();
[c, p] = await open('Object.defineProperty(navigator,"connection",{value:{saveData:true,effectiveType:"4g"}});');
await p.locator('.mm-gbtn').filter({ visible: true }).first().hover();
ck('economia de dados: nada é preparado', (await hints(p)) === 0);
await c.close();
[c, p] = await open('Object.defineProperty(navigator,"connection",{value:{saveData:false,effectiveType:"2g"}});');
await p.locator('.mm-gbtn').filter({ visible: true }).first().hover();
ck('rede 2g: nada é preparado', (await hints(p)) === 0);
await c.close();
[c, p] = await open();
await p.locator('.mm-gbtn').filter({ visible: true }).first().focus();
ck('foco programático (sem Tab) não conta como gesto', (await hints(p)) === 0);
await p.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
let reached = false;
for (let i = 0; i < 40 && !reached; i++) {
    await p.keyboard.press('Tab');
    reached = await p.evaluate(() => !!document.activeElement?.closest('.mm-gbtn'));
}
ck('o Tab chega ao botão do Google', reached);
ck('Tab até o botão do Google prepara a conexão', reached && (await hints(p)) === 1);
await c.close(); await browser.close();
console.log(`\n${n} verificações, ${fail} falhas`); process.exit(fail ? 1 : 0);
