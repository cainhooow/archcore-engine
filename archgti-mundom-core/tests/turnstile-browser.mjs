// MUNDO-237: Turnstile no Fluid Checkout e na Minha Conta, no laboratório. STORE=http://<lab> LAB_WEB=<contêiner> node turnstile-browser.mjs
// O laboratório não tem internet: api.js é substituído no navegador e o Siteverify é simulado no servidor. A ida real ao Cloudflare NÃO é coberta.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(new URL('../../archgti-panel2/web/package.json', import.meta.url))('@playwright/test');
const base = process.env.STORE, web = process.env.LAB_WEB;
if (!web || !/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base || '')) { console.error('FAIL somente laboratório'); process.exit(1); }
const host = new URL(base).host;
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', web, 'php', '-d', 'memory_limit=512M', '-r', `$_SERVER["HTTP_HOST"]="${host}"; require "/var/www/html/wp-load.php"; ${code}`], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim().split('\n').pop();
const mu = '/var/www/html/wp-content/mu-plugins/zz-qa-turnstile.php';
const MOCK = `<?php define('MUNDOM_TURNSTILE_SITE_KEY','1x00000000000000000000AA'); define('MUNDOM_TURNSTILE_SECRET','lab-only');
add_filter('pre_http_request', static function ($r, $a, $url) { if (!str_contains($url, 'turnstile/v0/siteverify')) return $r; $t = (string) ($a['body']['response'] ?? ''); $ok = preg_match('/^ok-([a-z]+)-/', $t, $m) === 1;
  return ['response' => ['code' => 200], 'headers' => [], 'body' => wp_json_encode(['success' => $ok, 'hostname' => wp_parse_url(home_url(), PHP_URL_HOST), 'action' => $m[1] ?? '', 'challenge_ts' => gmdate('c')])]; }, PHP_INT_MAX, 3);
if (!empty($_COOKIE['qa_google'])) add_filter('archgti_mundom/auth/google', static function () { ob_start(); echo '<div class="mm-gwrap"><button type="button" class="mm-gbtn" aria-disabled="true" data-ag-locked data-ag-post="/?qa-google=1" data-ag-fields="{}">Google</button>'; \\ArchGTi\\MundoM\\Core\\Security\\Turnstile::widget('google'); echo '</div>'; return ob_get_clean(); }, 99);`;
const mock = (on) => execFileSync('docker', ['exec', '-i', web, 'sh', '-c', on ? `cat > ${mu}` : `rm -f ${mu}`], { input: on ? MOCK : '' });
const enable = (areas) => wp(`update_option("mundom_turnstile",json_decode('${JSON.stringify(areas)}',true)); echo 1;`);
// Simulação mínima do api.js: desenha um campo com token e gera outro a cada reset. window.__bad força token reprovado.
const STUB = `(()=>{let n=0;const els={};const val=(o)=>window.__bad?'bad':'ok-'+o.action+'-'+Date.now()+'-'+(++n);const draw=(id)=>{const {el,o}=els[id];el.innerHTML='<input type="hidden" name="cf-turnstile-response" value="'+(sessionStorage.qaHold?'':val(o))+'"><span class="qa-ts">verificação</span>';};
window.__release=()=>{sessionStorage.removeItem('qaHold');for(const id in els){const {el,o}=els[id];el.querySelector('input').value=val(o);o.callback&&o.callback()}};
window.turnstile={render(el,o){const id='w'+(++n);els[id]={el,o};draw(id);return id},reset(id){if(els[id]){window.__resets=(window.__resets||0)+1;draw(id)}}};window.agTurnstileReady&&window.agTurnstileReady();})();`;
let fails = 0; const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n').slice(0, 4).join(' | ').slice(0, 500)); } };
const vid = Number(wp('$p=get_page_by_path("mm-jeans",OBJECT,"product")??null; $ids=$p?wc_get_product($p->ID)->get_children():[]; foreach($ids as $v){$x=wc_get_product($v); $x->set_stock_quantity(50); $x->set_stock_status("instock"); $x->save(); echo $v; break;}'));
const email = `ts.${Date.now().toString(36)}@example.invalid`, pass = 'Lab-ts-Senha-9x!';
wp(`wc_create_new_customer("${email}","", "${pass}"); echo 1;`);
const browser = await chromium.launch();
let api = 0;
const open = async () => { const c = await browser.newContext({ locale: 'pt-BR', viewport: { width: 1366, height: 900 } }); await c.route('**/challenges.cloudflare.com/**', (r) => { api++; return r.fulfill({ contentType: 'application/javascript', body: STUB }); }); const p = await c.newPage(); p.setDefaultTimeout(15000); return { c, p }; };
async function toPayment(p) {
  await p.goto(`${base}/?add-to-cart=${vid}`, { waitUntil: 'networkidle' }); await p.goto(base + '/checkout/', { waitUntil: 'networkidle' });
  if (await p.locator('#billing_email').isVisible()) { await p.fill('#billing_email', `conv.${Date.now()}@example.invalid`); await p.getByRole('button', { name: /Prosseguir à entrega/ }).click(); }
  await p.locator('[name=shipping_first_name]').waitFor();
  for (const [k, v] of Object.entries({ shipping_first_name: 'Teste', shipping_last_name: 'Laboratorio', shipping_postcode: '11900-000', shipping_address_1: 'Rua Lab', shipping_city: 'Registro', shipping_number: '10', shipping_neighborhood: 'Centro' })) if (await p.locator(`[name=${k}]`).isVisible().catch(() => false)) await p.fill(`[name=${k}]`, v);
  if (await p.locator('select[name=shipping_state]').count()) await p.selectOption('select[name=shipping_state]', 'SP');
  await p.waitForTimeout(800); await p.evaluate(() => window.jQuery(document.body).trigger('update_checkout')); await p.waitForTimeout(3500);
  await p.getByRole('button', { name: /Prosseguir ao faturamento/ }).click();
  const doc = p.locator('[name=billing_persontype]'); if (await doc.count()) { await doc.waitFor(); await p.selectOption('[name=billing_persontype]', '1'); await p.waitForTimeout(600); await p.fill('[name=billing_cpf]', '529.982.247-25'); }
  if (await p.locator('[name=billing_phone]').isVisible().catch(() => false)) await p.fill('[name=billing_phone]', '(13) 99999-0000');
  await p.getByRole('button', { name: /Prosseguir ao pagamento/ }).click(); await p.locator('input[name=payment_method][value=cod]').waitFor({ state: 'attached' });
  await p.locator('input[name=payment_method][value=cod]').check({ force: true }); await p.waitForTimeout(1500);
}
const orders = () => Number(wp('echo count(wc_get_orders(["limit"=>-1,"return"=>"ids","status"=>array_keys(wc_get_order_statuses())]));'));
const place = (p) => p.locator('button[name=woocommerce_checkout_place_order]:visible').first().click();
try {
  mock(true); enable({});
  await step('desligado: nenhum widget nem api.js no login, cadastro e checkout', async () => {
    const s = await open(); api = 0; await s.p.goto(base + '/my-account/', { waitUntil: 'networkidle' }); assert.equal(await s.p.locator('.ag-turnstile').count(), 0);
    await toPayment(s.p); assert.equal(await s.p.locator('.ag-turnstile').count(), 0); assert.equal(api, 0, 'api.js pedido com tudo desligado'); await place(s.p); await s.p.waitForURL(/order-received/, { timeout: 40000 }); await s.c.close();
  });
  enable({ login: true, register: true, checkout: true });
  await step('checkout ligado: reprovado não cria pedido nem apaga o formulário; o novo token conclui', async () => {
    const s = await open(); await toPayment(s.p); await s.p.locator('.ag-turnstile input[name=cf-turnstile-response]').first().waitFor({ state: 'attached' });
    assert.equal(await s.p.locator('.ag-turnstile input[name=cf-turnstile-response]').count(), 1, 'um único widget após atualizações por AJAX');
    const before = orders(); await s.p.evaluate(() => { document.querySelector('.ag-turnstile input').value = 'bad'; }); await place(s.p);
    await s.p.getByText(/verificação de segurança (expirou|não)/i).first().waitFor({ timeout: 30000 }); assert.equal(orders(), before, 'pedido criado sem verificação');
    assert.equal(await s.p.inputValue('[name=shipping_address_1]'), 'Rua Lab', 'formulário apagado');
    await s.p.waitForFunction(() => document.querySelector('.ag-turnstile input')?.value.startsWith('ok-checkout-'), null, { timeout: 15000 });
    await s.p.waitForTimeout(2000); await place(s.p); await s.p.waitForURL(/order-received/, { timeout: 40000 }); assert.equal(orders(), before + 1); await s.c.close();
  });
  await step('login ligado: reprovado não entra; aprovado entra', async () => {
    const s = await open(); await s.p.goto(base + '/my-account/', { waitUntil: 'networkidle' });
    const form = s.p.locator('form.woocommerce-form-login'); await form.locator('.ag-turnstile input').waitFor({ state: 'attached' });
    await form.locator('#username').fill(email); await form.locator('#password').fill(pass);
    await s.p.evaluate(() => { document.querySelector('form.woocommerce-form-login .ag-turnstile input').value = 'bad'; });
    await Promise.all([s.p.waitForNavigation(), form.locator('button[name=login]').click()]);
    const logged = async () => (await s.c.cookies()).some((k) => k.name.startsWith('wordpress_logged_in'));
    assert.ok(!(await logged()), 'entrou com verificação reprovada');
    await form.locator('.ag-turnstile input').waitFor({ state: 'attached' }); await form.locator('#username').fill(email); await form.locator('#password').fill(pass);
    await Promise.all([s.p.waitForNavigation(), form.locator('button[name=login]').click()]); assert.ok(await logged(), 'não entrou com verificação aprovada'); await s.c.close();
  });
  await step('botão indisponível até a verificação concluir: login, cadastro e Finalizar pedido', async () => {
    const locked = async (loc) => (await loc.getAttribute('aria-disabled')) === 'true';
    const s = await open(); await s.p.addInitScript(() => { if (!sessionStorage.qaReleased) sessionStorage.qaHold = '1'; });
    await s.p.goto(base + '/my-account/', { waitUntil: 'networkidle' });
    const login = s.p.locator('form.woocommerce-form-login button[name=login]'), reg = s.p.locator('form.woocommerce-form-register button[name=register]');
    await s.p.waitForTimeout(1200); assert.ok(await locked(login), 'entrar liberado antes da verificação'); if (await reg.count()) assert.ok(await locked(reg), 'cadastrar liberado antes da verificação');
    assert.ok(await s.p.getByText('Aguardando a verificação de segurança').first().isVisible(), 'sem aviso de espera');
    await s.p.locator('form.woocommerce-form-login #username').fill(email); await s.p.locator('form.woocommerce-form-login #password').fill(pass);
    let posted = false; s.p.on('request', (r) => { if (r.method() === 'POST' && r.url().includes('/my-account')) posted = true; });
    await login.click({ force: true }); await s.p.locator('form.woocommerce-form-login #password').press('Enter'); await s.p.waitForTimeout(1000); assert.ok(!posted, 'formulário enviado sem verificação');
    await s.p.evaluate(() => window.__release()); await s.p.waitForTimeout(800); assert.ok(!(await locked(login)), 'entrar continuou bloqueado'); await s.c.close();
    const c = await open(); await c.p.addInitScript(() => { sessionStorage.qaHold = '1'; }); await toPayment(c.p); await c.p.waitForTimeout(1200);
    const btn = c.p.locator('button[name=woocommerce_checkout_place_order]:visible').first(); assert.ok(await locked(btn), 'finalizar liberado antes da verificação');
    const before = orders(); await btn.click({ force: true }); await c.p.waitForTimeout(3000); assert.equal(orders(), before, 'pedido criado antes da verificação');
    await c.p.evaluate(() => window.__release()); await c.p.waitForTimeout(800); assert.ok(!(await locked(btn)), 'finalizar continuou bloqueado'); await c.c.close();
  });
  await step('cadastro em etapas: um desafio por tela, visível na etapa 1; Continuar e Google travados até concluir', async () => {
    for (const viewport of [{ width: 375, height: 800 }, { width: 1366, height: 900 }]) {
      const s = await open(); await s.p.setViewportSize(viewport); await s.c.addCookies([{ name: 'qa_google', value: '1', url: base }]); await s.p.addInitScript(() => { sessionStorage.qaHold = '1'; });
      const starts = []; await s.c.route('**/?qa-google=1', (r) => { starts.push(r.request().postData() || ''); return r.fulfill({ contentType: 'text/html', body: 'ok' }); });
      await s.p.goto(base + '/my-account/#criar-conta', { waitUntil: 'networkidle' });
      const form = s.p.locator('form.woocommerce-form-register'), next = form.locator('.ac-steps__next'), g = form.locator('.mm-gbtn');
      await next.waitFor(); await s.p.waitForTimeout(500);
      assert.equal(await s.p.locator('.ag-turnstile:visible').count(), 1, 'um desafio visível');
      assert.ok(await form.locator('.ag-turnstile[data-action=register]').isVisible(), 'desafio do cadastro escondido');
      for (const b of [next, g]) assert.equal(await b.getAttribute('aria-disabled'), 'true', 'botão liberado antes da verificação');
      await form.locator('#reg_ac_first_name, input[type=text]').first().fill('Teste');
      await next.click({ force: true }); await form.locator('input[type=text]').first().press('Enter'); await g.click({ force: true });
      assert.match(await form.locator('.ac-steps__lbl').textContent(), /Etapa 1/, 'avançou sem verificação'); assert.equal(starts.length, 0);
      await s.p.evaluate(() => window.__release()); await s.p.waitForTimeout(600);
      for (const b of [next, g]) assert.equal(await b.getAttribute('aria-disabled'), null, 'botão continuou travado');
      await next.click(); assert.match(await form.locator('.ac-steps__lbl').textContent(), /Etapa 2/);
      assert.ok(await form.locator('.ag-turnstile[data-action=register]').isVisible(), 'desafio sumiu na etapa 2');
      await form.locator('.ac-steps__back').click(); await g.click(); await s.p.waitForTimeout(800);
      assert.equal(starts.length, 1, 'Google não iniciou'); assert.match(starts[0], /cf-turnstile-google=ok-register-/, 'resposta do formulário não foi enviada ao Google: ' + starts[0].slice(0, 300));
      await s.p.goto(base + '/my-account/', { waitUntil: 'networkidle' }); await s.p.evaluate(() => window.__release()); await s.p.waitForTimeout(600);
      assert.equal(await s.p.locator('form.woocommerce-form-login .mm-gbtn').getAttribute('aria-disabled'), null, 'Google da aba Entrar travado');
      await s.p.locator('.ac-auth__tabs [data-ac-auth=register]').click(); await s.p.waitForTimeout(600);
      assert.equal(await s.p.locator('form.woocommerce-form-register .ag-turnstile[data-action=register] input').count(), 1, 'trocar de aba não desenhou o desafio');
      await s.c.close();
    }
  });
  await step('API da loja sem token: 403', async () => {
    const r = await fetch(base + '/wp-json/wc/store/v1/checkout', { method: 'POST', headers: { 'content-type': 'application/json' }, body: '{}' });
    assert.equal(r.status, 403); assert.match(await r.text(), /mundom_turnstile_missing/);
  });
} finally {
  enable({}); mock(false); await browser.close(); wp(`require_once ABSPATH."wp-admin/includes/user.php"; $u=get_user_by("email","${email}"); if($u) wp_delete_user($u->ID); echo 1;`);
}
console.log(fails ? `FAIL ${fails}` : 'tudo ok'); process.exit(fails ? 1 : 0);
