// Marketing Engine: editor visual de automações — tempos por lista pronta (nunca número digitado) e gatilho "Checkout parado" exposto.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.dirname + '/../web/package.json')('@playwright/test');
const BASE = process.env.STORE || 'http://172.25.0.3', C = process.env.LABC || 'mm-acs-web', IP = process.env.LABIP || '172.25.0.3';
const php = (c) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', '-r', '$_SERVER["HTTP_HOST"]="' + IP + '"; require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' }).trim();
const PW = 'Qa-' + Math.random().toString(36).slice(2, 12) + '-9!';
let fails = 0; const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n')[0].slice(0, 300)); } };
const uid = php('$e="tmpme@example.invalid"; $u=get_user_by("email",$e); $id=$u?$u->ID:wp_insert_user(["user_login"=>"tmpme","user_pass"=>"x","user_email"=>$e,"role"=>"administrator"]); wp_set_password("' + PW + '",$id); echo $id;');
const wf = +php('echo agme_wf_from_recipe("checkout");');
const b = await chromium.launch();
try {
  for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
    await step(`${label}: gatilho de checkout parado e espera são listas prontas e persistem`, async () => {
      const p = await (await b.newContext({ viewport: vp })).newPage(); p.setDefaultTimeout(15000);
      await p.goto(BASE + '/wp-login.php'); await p.fill('#user_login', 'tmpme'); await p.fill('#user_pass', PW); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
      await p.goto(`${BASE}/dashboard/estudio/automacoes?id=${wf}`, { waitUntil: 'networkidle' });
      await p.getByText(/sair do checkout sem comprar/).first().click();
      const when = p.getByLabel('Tempo parado', { exact: true }); await when.waitFor();
      assert.equal(await p.locator('input[type=number]').count(), 0, 'campo numérico exposto ao lojista');
      await when.selectOption({ label: '2 horas' }); await p.waitForTimeout(1500);
      await p.waitForTimeout(2500);
      await p.reload({ waitUntil: 'networkidle' }); await p.waitForTimeout(1500);
      assert.match(await p.locator('body').innerText(), /sair do checkout sem comprar \(120 min\)/, 'tempo não persistiu depois de recarregar');
    });
  }
} finally {
  php('require_once ABSPATH."wp-admin/includes/user.php"; wp_delete_user(' + uid + '); global $wpdb; $wpdb->delete(agme_table("workflows"),["id"=>' + wf + ']);');
  await b.close();
}
console.log(fails ? `\n${fails} falha(s)` : '\ntudo ok'); process.exit(fails ? 1 : 0);
