// Botão do Google no DOM das telas reais. Uso: LAB_URL=http://ip ON=1|0 PRODUCT=id SHOTS=dir node surfaces.mjs
import { createRequire } from 'node:module';
const { chromium } = createRequire(new URL('../../../archgti-panel2/web/package.json', import.meta.url))('@playwright/test');
import { STUB } from './turnstile-stub.mjs';
const { LAB_URL: base, ON, PRODUCT, SHOTS } = process.env, on = ON === '1';
let n = 0, fail = 0; const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' ' + extra)); };
const browser = await chromium.launch();
const gbtn = (p) => p.locator('.mm-gbtn');
for (const [size, viewport] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 375, height: 800 }]]) {
  const ctx = await browser.newContext({ viewport }); await ctx.route('**/challenges.cloudflare.com/**', (r) => r.fulfill({ contentType: 'application/javascript', body: STUB })); const page = await ctx.newPage(); const errors = []; page.on('pageerror', (e) => errors.push(e.message));
  const tag = `${size} ${on ? 'ligado' : 'desligado'}`;
  await page.goto(base + '/my-account/');
  const visible = async () => (await gbtn(page).filter({ visible: true }).count());
  ck(`${tag}: Minha conta, entrar: ${on ? 'um botão visível' : 'nenhum botão'}`, (await visible()) === (on ? 1 : 0), `(${await visible()})`);
  if (!on) ck(`${tag}: marcador "em breve" continua desativado`, (await page.locator('button.ac-auth__google:disabled').count()) >= 1);
  else ck(`${tag}: sem marcador "em breve"`, (await page.locator('button.ac-auth__google').count()) === 0);
  await page.screenshot({ path: `${SHOTS}/conta-entrar-${size}-${on ? 'on' : 'off'}.png`, fullPage: true });
  const tab = page.locator('[role=tab][data-ac-auth="register"]');
  if (await tab.count()) { await tab.click(); ck(`${tag}: Minha conta, criar conta: ${on ? 'um botão visível' : 'nenhum botão'}`, (await visible()) === (on ? 1 : 0), `(${await visible()})`); await page.screenshot({ path: `${SHOTS}/conta-criar-${size}-${on ? 'on' : 'off'}.png`, fullPage: true }); }
  else ck(`${tag}: aba de criar conta presente`, false);
  await page.goto(base + '/auth/'); ck(`${tag}: página antiga [mundomauth] leva à Minha conta`, new URL(page.url()).pathname === '/my-account/', new URL(page.url()).pathname);
  await page.goto(`${base}/?add-to-cart=${PRODUCT}`); await page.goto(base + '/checkout/'); await page.waitForLoadState('networkidle').catch(() => {});
  ck(`${tag}: chegou ao checkout com produto`, new URL(page.url()).pathname.startsWith('/checkout'), new URL(page.url()).pathname);
  const inDom = await gbtn(page).count(); ck(`${tag}: checkout ${on ? 'tem o botão no formulário de entrada' : 'sem botão'}`, on ? inDom >= 1 : inDom === 0, `(${inDom})`);
  if (on) {
    const opener = page.locator('a.showlogin, [data-flyout-toggle][data-flyout-target*="login"], a[href*="login"]:has-text("Log in"), a:has-text("Entrar"), a:has-text("Faça login"), a:has-text("Log in")').filter({ visible: true }).first();
    if (await opener.count()) await opener.click().catch(() => {});
    await gbtn(page).first().waitFor({ state: 'visible', timeout: 4000 }).catch(() => {});
    ck(`${tag}: o cliente consegue ver o botão no checkout`, (await visible()) >= 1, `(abridores: ${await opener.count()})`);
    await page.screenshot({ path: `${SHOTS}/checkout-${size}-on.png`, fullPage: true });
  }
  await ctx.clearCookies(); await page.goto(base + '/my-account/');
  await page.locator('#username').fill('telas'); await page.locator('#password').fill('Senha-Telas-1!x'); await page.waitForFunction(() => !window.turnstile || document.querySelector('.ag-turnstile input'), null, { timeout: 8000 }).catch(() => {}); await page.evaluate(() => window.__release && window.__release()); await page.locator('button[name=login]').click(); await page.waitForLoadState('load');
  ck(`${tag}: entrada com senha continua funcionando`, (await ctx.cookies()).some((c) => c.name.startsWith('wordpress_logged_in')));
  ck(`${tag}: conta conectada não mostra o botão de entrada`, (await visible()) === 0);
  ck(`${tag}: sem erro de JavaScript`, errors.length === 0, errors.slice(0, 2).join(' | '));
  await ctx.close();
}
await browser.close();
console.log(`\n${n} verificações, ${fail} falhas`); process.exit(fail ? 1 : 0);
