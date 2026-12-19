/* MUNDO-211: validação real no celular por função (Pixel 7). Usuários sintéticos do laboratório; nada é gravado além dos usuários. node tests/roles-browser.cjs */
const path = require('path'), assert = require('assert'), cp = require('child_process');
const ROOT = path.resolve(__dirname, '..'); const { chromium, devices } = require(path.join(ROOT, 'web/node_modules/@playwright/test'));
const wp = (code) => cp.execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
(async () => {
  const { Client, URL_, env } = await import(path.join(ROOT, 'tests/client.mjs')); const u = new URL(URL_);
  wp('$o=get_option("archpanel2_modules",[]); $o["schema"]=$o["schema"]??1; $o["state"]=$o["state"]??[]; $o["state"]["role-workspaces"]=["on"=>true]; $o["state"]["own-delivery"]=["on"=>true]; update_option("archpanel2_modules",$o); delete_option("ap2_roles_v"); do_action("init"); echo 1;');
  const mk = (login, role) => wp(`$u=get_user_by("login","${login}"); require_once ABSPATH."wp-admin/includes/user.php"; if($u){wp_delete_user($u->ID);} echo wp_insert_user(["user_login"=>"${login}","user_pass"=>"${env.LAB_PASS}","user_email"=>"${login}@example.test","role"=>"${role}"]);`);
  mk('qa_b_ent', 'ag_entregador'); mk('qa_b_vend', 'ag_vendedor');
  const b = await chromium.launch(); let ok = 0, fail = 0; const t = async (n, f) => { try { await f(); ok++; console.log('ok  ', n); } catch (e) { fail++; console.log('FALHA', n, e.message.split('\n')[0]); } };
  const open = async (login) => { const c = await new Client().login(login); const x = await b.newContext({ ...devices['Pixel 7'], locale: 'pt-BR' }); await x.addCookies([...c.jar.values()].map((k) => ({ name: k.name, value: k.value, domain: u.hostname, path: k.path }))); const p = await x.newPage(); p.setDefaultTimeout(8000); const errs = []; p.on('pageerror', (e) => errs.push(e.message)); return { p, errs, x }; };
  const noOverflow = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
  const body = (p) => p.locator('body').innerText();
  {
    const { p, errs, x } = await open('qa_b_ent');
    await t('entregador: abre Minhas entregas no celular, sem rolagem lateral', async () => { await p.goto(URL_ + '/dashboard/minhas-entregas', { waitUntil: 'networkidle' }); assert.match(await body(p), /entrega/i); assert.ok(await noOverflow(p), 'rolagem horizontal'); });
    await t('entregador: telas de gestão não aparecem nem abrem (Pedidos, Agenda, Configurações)', async () => {
      for (const r of ['pedidos', 'agenda', 'config-horarios', 'modulos']) { await p.goto(URL_ + '/dashboard/' + r, { waitUntil: 'networkidle' }); const s = await body(p); assert.doesNotMatch(s, /Horários e capacidade da loja|Módulos e recursos/, r); assert.equal(await p.locator('tbody tr').count(), 0, 'lista de ' + r + ' renderizou linhas'); }
    });
    await t('entregador: sem erros de script', async () => assert.deepStrictEqual(errs, [])); await x.close();
  }
  {
    const { p, errs, x } = await open('qa_b_vend');
    await t('vendedor: vê Pedidos, não vê Minhas entregas nem configurações', async () => {
      await p.goto(URL_ + '/dashboard/pedidos', { waitUntil: 'networkidle' }); assert.ok(await noOverflow(p), 'rolagem horizontal'); assert.match(await body(p), /Pedidos/);
      for (const r of ['minhas-entregas', 'config-horarios', 'modulos']) { await p.goto(URL_ + '/dashboard/' + r, { waitUntil: 'networkidle' }); assert.doesNotMatch(await body(p), /Horários e capacidade da loja|Módulos e recursos/, r); }
    });
    await t('vendedor: sem erros de script', async () => assert.deepStrictEqual(errs, [])); await x.close();
  }
  wp('require_once ABSPATH."wp-admin/includes/user.php"; foreach(["qa_b_ent","qa_b_vend"] as $l){ $u=get_user_by("login",$l); if($u) wp_delete_user($u->ID);} echo 1;');
  console.log(ok + ' ok, ' + fail + ' falhas'); await b.close(); process.exit(fail ? 1 : 0);
})();
