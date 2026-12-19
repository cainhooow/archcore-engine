import fs from 'node:fs';
import { createRequire } from 'node:module';
import { env, EVIDENCE, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'pt-BR' })).newPage(); p.setDefaultTimeout(15000);
const errors = []; p.on('pageerror', (e) => errors.push(String(e))); p.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
await p.goto(URL_ + '/dashboard/login/'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', env.LAB_PASS); await p.locator('#wp-submit').click(); await p.waitForURL(/dashboard\/$/);
const out = []; const ok = (n, c, d = '') => { out.push({ n, ok: !!c, d }); console.log(c ? 'OK  ' : 'FAIL', n, d); };
fs.mkdirSync(EVIDENCE + '/screenshots/native', { recursive: true });
const shot = (n) => p.screenshot({ path: `${EVIDENCE}/screenshots/native/${n}.jpg`, type: 'jpeg', quality: 70, fullPage: true });
await p.goto(URL_ + '/dashboard/emails-loja/customer_processing_order'); await p.locator('main h1').waitFor();
const frame = p.locator('iframe[title^="Pré-visualização"]'); await frame.waitFor();
ok('e-mail: iframe com sandbox e conteúdo', (await frame.getAttribute('sandbox')) === '' && (await frame.getAttribute('srcdoc')).includes('Maria'));
await p.getByRole('button', { name: 'Celular' }).click(); ok('e-mail: modo celular 375px', (await frame.evaluate((e) => e.getBoundingClientRect().width)) === 375);
await p.getByRole('button', { name: 'Texto simples' }).click(); ok('e-mail: alternativa em texto', await p.locator('pre').first().isVisible()); await shot('email-editor');
for (const [path, h] of [['entrega-zonas', 'Zonas'], ['entrega-diagnostico', 'Diagnóstico de entrega'], ['pagamentos', 'Formas de pagamento'], ['pagamentos-saude', 'Saúde'], ['emails-identidade', 'Identidade'], ['vendas-situacao', 'Situação'], ['vendas-estoque', 'estoque'], ['vendas-engajamento', 'Favoritos'], ['atributos', 'Atributos'], ['impostos-aliquotas', 'Alíquotas'], ['acoes-agendadas', 'Ações'], ['reembolsos', 'Reembolsos']]) {
  await p.goto(`${URL_}/dashboard/${path}`); await p.locator('main h1').waitFor(); await p.locator('[aria-busy="true"]').first().waitFor({ state: 'detached' }).catch(() => {});
  const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  ok(`tela ${path}`, (await p.locator('main h1').innerText()).toLowerCase().includes(h.toLowerCase()) && !(await p.locator('main > [role=alert]').count()) && over <= 1, `overflow ${over}`); await shot(path);
}
await p.goto(URL_ + '/dashboard/entrega-zonas/novo'); await p.locator('main h1').waitFor(); ok('zona: formulário com repetidor de formas', (await p.getByText('Formas de entrega desta zona').count()) > 0); await shot('zona-nova');
ok('sem erros de console', errors.length === 0, errors.slice(0, 3).join(' | '));
fs.writeFileSync(new URL('./native-browser.json', import.meta.url), JSON.stringify(out, null, 1)); await b.close(); process.exit(out.every((x) => x.ok) ? 0 : 1);
