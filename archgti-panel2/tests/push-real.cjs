// Ciclo real: Chrome instalado -> botão da tela -> FCM -> envio do laboratório -> Service Worker. Requer internet.
const path = require('path'), fs = require('fs'), os = require('os');
const { chromium } = require(path.join(__dirname, '../web/node_modules/@playwright/test'));
(async () => {
  const { URL_, env } = await import('./client.mjs');
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ap2push-'));
  const ctx = await chromium.launchPersistentContext(dir, { channel: 'chrome', headless: process.env.HEADED !== '1',
    args: ['--unsafely-treat-insecure-origin-as-secure=' + new URL(URL_).origin],
    ignoreDefaultArgs: ['--disable-background-networking', '--disable-component-update', '--disable-sync'] });
  await ctx.grantPermissions(['notifications'], { origin: new URL(URL_).origin });
  const page = await ctx.newPage();
  await page.goto(URL_ + '/wp-login.php?redirect_to=' + encodeURIComponent(URL_ + '/dashboard/'));
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.click('#wp-submit');
  await page.waitForURL(/dashboard/);
  await page.goto(URL_ + '/dashboard/notificacoes?aba=preferencias');
  const card = page.getByRole('heading', { name: 'Avisos no aparelho' }).locator('..');
  await card.waitFor().catch(async (e) => { console.log(page.url(), (await page.locator('body').innerText()).slice(0, 600)); process.exit(1); });
  console.log('secure', await page.evaluate(() => isSecureContext), 'antes:', (await card.innerText()).replace(/\n/g, ' | '));
  await card.getByRole('button', { name: /Ativar neste aparelho|Concluir ativação/ }).click();
  await page.waitForTimeout(18000);
  console.log('depois:', (await card.innerText()).replace(/\n/g, ' | '));
  await page.reload(); await card.waitFor(); await page.waitForTimeout(2500);
  console.log('após recarregar:', (await card.innerText()).replace(/\n/g, ' | '));
  const test = card.getByRole('button', { name: 'Enviar aviso de teste' });
  if (await test.count()) {
    // A rede do laboratório é isolada: o PHP monta a requisição real e este processo a entrega ao FCM.
    const php = 'require "/var/www/html/wp-load.php"; add_filter("pre_http_request", function($p,$a,$u){ echo "REQ",json_encode(["url"=>$u,"headers"=>$a["headers"],"body"=>base64_encode($a["body"])]),PHP_EOL; return ["response"=>["code"=>201],"body"=>"","headers"=>[],"cookies"=>[]]; }, PHP_INT_MAX, 3); $u = get_user_by("login","admin")->ID; wp_set_current_user($u); delete_transient("ap2_push_test_".$u); \\ArchGTi\\Panel2\\Push::test();';
    const out = require('child_process').execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', php], { encoding: 'utf8' });
    for (const line of out.split('\n').filter((l) => l.startsWith('REQ'))) {
      const r = JSON.parse(line.slice(3));
      const res = await fetch(r.url, { method: 'POST', headers: r.headers, body: Buffer.from(r.body, 'base64') });
      console.log('resposta do serviço de push:', res.status, res.ok ? '' : (await res.text()).slice(0, 200));
    }
    await page.waitForTimeout(10000);
    console.log('recebidas:', await page.evaluate(async () => (await (await navigator.serviceWorker.ready).getNotifications()).map((n) => n.title)));
    console.log('final:', (await card.innerText()).replace(/\n/g, ' | '));
    for (const b of await card.getByRole('button', { name: /^Remover/ }).all()) { await b.click(); break; }
    await page.waitForTimeout(2000);
  }
  await ctx.close(); fs.rmSync(dir, { recursive: true, force: true });
})();
