// Round 9: cada superfície pública protegida recusa no SERVIDOR sem desafio válido, e o envio da nova senha exige o seu.
// Laboratório com Siteverify simulado (ok-<ação>-<n>). STORE=http://<lab> LAB_WEB=<contêiner>
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(new URL('../../archgti-panel2/web/package.json', import.meta.url))('@playwright/test');
const base = process.env.STORE, web = process.env.LAB_WEB;
if (!web || !/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base || '')) { console.error('FAIL somente laboratório'); process.exit(1); }
const host = new URL(base).host;
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', web, 'php', '-d', 'memory_limit=512M', '-r', `$_SERVER["HTTP_HOST"]="${host}"; require "/var/www/html/wp-load.php"; ${code}`], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
let n = 0, fail = 0;
const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' ' + extra)); };
const uniq = () => `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
wp('update_option("mundom_turnstile",["login"=>true,"register"=>true,"checkout"=>true,"forms"=>true]); $pg=(int)get_option("wp_page_for_privacy_policy"); if(!$pg||get_post_status($pg)!=="publish"){$pg=wp_insert_post(["post_title"=>"Privacidade","post_status"=>"publish","post_type"=>"page"]); update_option("wp_page_for_privacy_policy",$pg);} update_option("agce_leads_settings",["enabled"=>"1","interest"=>"1","alerts"=>"1","mint"=>""]); echo agce_leads_enabled()?1:0;');
const leadsOn = wp('echo agce_leads_enabled() ? "on" : "off";') === 'on';
if (!leadsOn) { console.error('FAIL avisos de produto não ligaram no laboratório: o teste não valeria nada'); process.exit(1); }
const challengeText = (t) => { try { t = JSON.parse(t).message ?? t; } catch { /* corpo não é JSON */ } return /rob[ôo]|verifica[cç][aã]o de seguran/i.test(String(t)); };
const refusedByChallenge = async (resp) => resp.status === 403 && challengeText(await resp.text());
// ---- newsletter (formulário clássico, multipart/urlencoded)
const subscribe = (fields) => fetch(`${base}/wp-json/agme/v1/subscribe`, { method: 'POST', headers: { accept: 'application/json', 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ email: `n.${uniq()}@example.invalid`, consent: '1', ...fields }) });
let r = await subscribe({});
ck('newsletter sem desafio: 403 pela verificação de segurança', await refusedByChallenge(r), `${r.status}`);
r = await subscribe({ 'cf-turnstile-response': `ok-lead-${uniq()}` });
ck('newsletter com desafio de OUTRA ação: 403 pela verificação', await refusedByChallenge(r), `${r.status}`);
const tn = `ok-newsletter-${uniq()}`;
r = await subscribe({ 'cf-turnstile-response': tn });
ck('newsletter com desafio válido passa pelo desafio (resposta pública igual)', r.status !== 403, `${r.status}`);
r = await subscribe({ 'cf-turnstile-response': tn });
ck('newsletter: a mesma resposta não vale duas vezes (403 pela verificação)', await refusedByChallenge(r), `${r.status}`);
// ---- avisos de produto (JSON, resposta no cabeçalho)
const lead = (headers) => fetch(`${base}/wp-json/agce/v1/lead`, { method: 'POST', headers: { 'content-type': 'application/json', ...headers }, body: JSON.stringify({ email: `l.${uniq()}@example.invalid`, consent: true, types: ['prefs'], interests: ['novidades'] }) });
r = await lead({});
ck('avisos sem desafio: 403 pela verificação de segurança (não por recurso desligado)', await refusedByChallenge(r), `${r.status}`);
r = await lead({ 'x-turnstile-token': `ok-newsletter-${uniq()}` });
ck('avisos com desafio de outra ação: 403 pela verificação', await refusedByChallenge(r), `${r.status}`);
const tl = `ok-lead-${uniq()}`;
r = await lead({ 'x-turnstile-token': tl });
const body1 = await r.text();
ck('avisos com desafio válido passam do desafio (a regra de negócio responde, não a verificação)', r.status !== 403 && !challengeText(body1), `${r.status} ${body1.slice(0, 80)}`);
r = await lead({ 'x-turnstile-token': tl });
ck('avisos: a mesma resposta não vale duas vezes (403 pela verificação)', await refusedByChallenge(r), `${r.status}`);
// ---- envio da nova senha (navegador): o formulário da loja pede o desafio e o servidor recusa sem ele
const email = `rs.${uniq()}@example.invalid`, oldPass = 'Lab-Antiga-9x!', newPass = 'Lab-Nova-Senha-7y!';
const uid = wp(`$id=wc_create_new_customer("${email}","","${oldPass}"); echo $id;`);
const key = () => wp(`$u=get_userdata(${uid}); echo get_password_reset_key($u);`);
const hash = () => wp(`echo get_userdata(${uid})->user_pass;`);
const STUB = `(()=>{let n=0;window.turnstile={render(el,o){const v=window.__none?'':'ok-'+o.action+'-'+Date.now()+'-'+(++n);el.innerHTML='<input type="hidden" name="cf-turnstile-response" value="'+v+'">';o.callback&&v&&o.callback();return 'w'+n},reset(){}};window.agTurnstileReady&&window.agTurnstileReady();})();`;
const browser = await chromium.launch();
const open = async (flags = '') => {
    const c = await browser.newContext({ locale: 'pt-BR', viewport: { width: 1000, height: 900 } });
    await c.route('**/challenges.cloudflare.com/**', (rt) => rt.fulfill({ contentType: 'application/javascript', body: flags + STUB }));
    return [c, await c.newPage()];
};
const gotoReset = async (p) => { await p.goto(`${base}/my-account/lost-password/?key=${encodeURIComponent(key())}&id=${uid}`, { waitUntil: 'networkidle' }); };
let [c, p] = await open();
await gotoReset(p);
ck('formulário de nova senha tem o desafio da ação reset', (await p.locator('.ag-turnstile[data-action="reset"]').count()) === 1 && (await p.locator('input[name=password_1]').count()) === 1);
const before = hash();
// envio direto sem o campo do desafio (simula robô que ignora a tela): remove o campo e envia
await p.evaluate(() => document.querySelectorAll('[name="cf-turnstile-response"]').forEach((e) => e.remove()));
await p.evaluate(() => { document.querySelectorAll('[data-ag-locked]').forEach((b) => b.removeAttribute('data-ag-locked')); document.querySelectorAll('.ag-turnstile').forEach((e) => e.remove()); });
await p.fill('input[name=password_1]', newPass); await p.fill('input[name=password_2]', newPass);
await p.locator('button[name=wc_reset_password], button[type=submit].woocommerce-Button').first().click(); await p.waitForLoadState('networkidle');
ck('nova senha sem desafio é recusada e a senha NÃO muda', hash() === before);
await c.close();
[c, p] = await open();
await gotoReset(p);
await p.fill('input[name=password_1]', newPass); await p.fill('input[name=password_2]', newPass);
await p.waitForFunction(() => document.querySelector('[name="cf-turnstile-response"]')?.value);
await p.locator('button[name=wc_reset_password], button[type=submit].woocommerce-Button').first().click(); await p.waitForLoadState('networkidle');
ck('nova senha com desafio válido é aceita e a senha muda', hash() !== before);
ck('a senha nova entra (WordPress confere)', wp(`echo wp_check_password("${newPass}", get_userdata(${uid})->user_pass, ${uid}) ? "valid" : "invalid";`) === 'valid');
await c.close(); await browser.close();
wp(`require_once ABSPATH."wp-admin/includes/user.php"; wp_delete_user(${uid}); echo 1;`);
// ---- carregamento sob demanda: a folha de avisos de produto só puxa o Cloudflare quando abre
{
    const b2 = await chromium.launch();
    const c2 = await b2.newContext({ locale: 'pt-BR', viewport: { width: 1200, height: 900 } });
    let apiHits = 0;
    await c2.route('**/challenges.cloudflare.com/**', (rt) => { apiHits++; return rt.fulfill({ contentType: 'application/javascript', body: STUB }); });
    const pg = await c2.newPage();
    await pg.goto(`${base}/product/produto-de-teste-19/`, { waitUntil: 'networkidle' });
    ck('página de produto com a folha de avisos fechada: nenhuma requisição ao Cloudflare', apiHits === 0, `(${apiHits})`);
    const trigger = pg.locator('.agce-trigger, .agce-trigger-plain').first();
    if (await trigger.count()) {
        await trigger.click(); await pg.waitForTimeout(800);
        ck('ao abrir a folha, o desafio de avisos é carregado e desenhado', apiHits >= 1 && (await pg.locator('.ag-turnstile[data-action="lead"] input[name="cf-turnstile-response"]').count()) === 1, `(${apiHits})`);
    } else ck('há um botão que abre a folha de avisos no produto de teste', false);
    await b2.close();
}
console.log(`\n${n} verificações, ${fail} falhas`); process.exit(fail ? 1 : 0);
