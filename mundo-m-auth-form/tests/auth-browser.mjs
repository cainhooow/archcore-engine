// Fluxos reais do formulário no laboratório: cadastro, login certo e errado, recuperação sem revelar conta e bloqueio pela verificação humana.
// STORE=http://<lab> LAB_WEB=<contêiner> node auth-browser.mjs
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
const require = createRequire(new URL('../../archgti-panel2/web/package.json', import.meta.url));
const { chromium } = require('@playwright/test');
const base = process.env.STORE || 'http://172.25.0.3', web = process.env.LAB_WEB || 'mm-acs-web';
if (!/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base)) { console.error('FAIL somente laboratório'); process.exit(1); }
const wp = code => execFileSync('docker', ['exec', '-u', 'www-data', web, 'php', '-r', `$_SERVER["HTTP_HOST"]="${new URL(base).host}"; require "/var/www/html/wp-load.php"; ${code}`], { encoding: 'utf8' }).trim().split('\n').pop();
let failed = 0; const ok = (c, m) => { console.log((c ? 'ok ' : 'FAIL ') + m); if (!c) failed++; };
const id = Date.now().toString(36), mail = `qa.${id}@example.invalid`, pass = `Lab-${id}-Senha9!`;
const page_ = wp(`update_option("active_plugins",array_values(array_unique(array_merge((array)get_option("active_plugins"),["mundo-m-auth-form/index.php"])))); $p=get_page_by_path("qa-auth"); $i=$p?$p->ID:wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_name"=>"qa-auth","post_title"=>"QA auth","post_content"=>"[mundomauth]"]); update_option("mundom_auth_page_url",get_permalink($i)); delete_option("mundom_auth_guard"); echo get_permalink($i);`);
const mu = 'wp-content/mu-plugins/qa-human.php';
const block = on => execFileSync('docker', ['exec', web, 'sh', '-c', on ? `printf '%s' "<?php add_filter('mundom_auth_human_check', fn() => new WP_Error('human', 'x'), 99);" > ${mu}` : `rm -f ${mu}`]);
const browser = await chromium.launch();
const open = async () => { const c = await browser.newContext({ locale: 'pt-BR' }); const p = await c.newPage(); const errors = []; p.on('pageerror', e => errors.push(e.message)); await p.goto(page_, { waitUntil: 'load' }); return { c, p, errors }; };
const logged = async c => (await c.cookies()).some(k => k.name.startsWith('wordpress_logged_in'));
const submit = async (p, form) => { await Promise.all([p.waitForNavigation(), p.locator(`${form} button[type=submit]`).click()]); };
const register = async (p, email, login) => {
  await p.locator('#mundom-login-form [data-target=register]').click();
  for (const [n, v] of [['first_name', 'Teste'], ['last_name', 'Lab'], ['user_login', login], ['user_email', email], ['user_password', pass]]) await p.locator(`#reg_${n}`).fill(v);
  await submit(p, '#mundom-register-form');
};
const login = async (p, password) => { await p.locator('#user_login').fill(mail); await p.locator('#user_password').fill(password); await submit(p, '#mundom-login-form'); };
try {
  block(false);
  let s = await open(); await register(s.p, mail, `qa${id}`);
  ok(wp(`echo (int)email_exists("${mail}")>0?"sim":"nao";`) === 'sim', 'cadastro cria a conta');
  ok(!s.errors.length, 'sem erro de script no cadastro: ' + s.errors.join('; ')); await s.c.close();
  s = await open(); await login(s.p, 'senha-errada');
  ok(s.p.url().startsWith(page_) && s.p.url().includes('login_error=invalid_credentials') && !(await logged(s.c)), 'senha errada não entra e a mensagem fica na própria página');
  await login(s.p, pass); ok(await logged(s.c), 'senha certa entra'); await s.c.close();
  for (const email of [mail, `ninguem.${id}@example.invalid`]) {
    s = await open(); await s.p.locator('#mundom-login-form .mundom-forgot-link').click(); await s.p.locator('#forgot_email').fill(email); await submit(s.p, '#mundom-forgot-form');
    ok(s.p.url().includes('forgot_success=1'), 'recuperação responde igual com e sem conta'); await s.c.close();
  }
  block(true); await new Promise(r => setTimeout(r, 2500));
  s = await open(); await login(s.p, pass); ok(s.p.url().startsWith(page_) && s.p.url().includes('login_error=human_check') && !(await logged(s.c)), 'verificação reprovada bloqueia o login'); await s.c.close();
  s = await open(); await register(s.p, `bloq.${id}@example.invalid`, `bloq${id}`);
  ok(wp(`echo (int)email_exists("bloq.${id}@example.invalid")>0?"sim":"nao";`) === 'nao', 'verificação reprovada não cria conta'); await s.c.close();
} catch (e) { ok(false, 'exceção: ' + e.message); }
finally { block(false); await browser.close(); wp(`require_once ABSPATH."wp-admin/includes/user.php"; foreach(["${mail}","bloq.${id}@example.invalid"] as $m){$u=get_user_by("email",$m); if($u) wp_delete_user($u->ID);} echo 1;`); }
console.log(failed ? `FAIL ${failed}` : 'tudo ok'); process.exit(failed ? 1 : 0);
