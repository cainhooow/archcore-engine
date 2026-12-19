// Minha Conta (loja real, lab acs): cliente dono reagenda retirada; outro cliente não vê o formulário. Dados sintéticos.
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.dirname + '/../web/package.json')('@playwright/test');
const BASE = 'http://172.25.0.3', OUT = process.env.OUT || '/tmp/claude-1000/acux'; fs.mkdirSync(OUT, { recursive: true });
const php = (c) => execFileSync('docker', ['exec', '-u', 'www-data', 'mm-acs-web', 'php', '-r', '$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' }).trim();
const mkfx = () => JSON.parse(php(`foreach(wc_get_orders(["limit"=>-1,"return"=>"ids"]) as $i) wc_get_order($i)->delete(true);
global $wpdb; $wpdb->query("DELETE FROM ".ArchGTi\\Panel2\\Pickup::table());
foreach(["lab_cli_a","lab_cli_b"] as $u){ if(!username_exists($u)) wp_insert_user(["user_login"=>$u,"user_pass"=>"Lab-".$u."-9x!","user_email"=>$u."@example.invalid","role"=>"customer"]); }
$a=get_user_by("login","lab_cli_a")->ID; $av=ArchGTi\\Panel2\\Pickup::available(); $d=array_key_first($av); $slots=$av[$d];
$o=wc_create_order(["customer_id"=>$a]); $i=new WC_Order_Item_Shipping(); $i->set_method_id("local_pickup"); $o->add_item($i); $o->set_billing_email("lab_cli_a@example.invalid"); $o->set_status("processing"); $o->save();
$o->update_meta_data("_ag_pick",["day"=>$d,"slot"=>$slots[0],"at"=>time()]); $o->save(); ArchGTi\\Panel2\\Pickup::take($o->get_id());
echo json_encode(["id"=>$o->get_id(),"day"=>$d,"from"=>$slots[0],"to"=>$slots[2],"url"=>$o->get_view_order_url()]);`));
const b = await chromium.launch(); let fails = 0;
const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n').slice(0, 4).join(' | ').slice(0, 500)); } };
const login = async (p, u) => { await p.goto(BASE + '/my-account/', { waitUntil: 'networkidle' }); await p.fill('#username', u); await p.fill('#password', 'Lab-' + u + '-9x!'); await p.locator('button[name=login]').click(); await p.waitForURL(/my-account/); };
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  const fx = mkfx(); const ctx = await b.newContext({ viewport: vp, locale: 'pt-BR' }); const p = await ctx.newPage(); p.setDefaultTimeout(12000);
  await step(`${label}: dono reagenda a retirada e vê a confirmação`, async () => {
    await login(p, 'lab_cli_a'); await p.goto(fx.url, { waitUntil: 'networkidle' });
    const sec = p.locator('.ag-pick-account'); await sec.waitFor(); await p.screenshot({ path: `${OUT}/reagendar-${label}.png`, fullPage: true });
    await p.selectOption('select[name=ag_pick_new]', fx.day + '|' + fx.to); await sec.getByRole('button').click();
    await p.getByText('Retirada reagendada.').first().waitFor();
    const m = JSON.parse(php(`$o=wc_get_order(${fx.id}); echo json_encode($o->get_meta("_ag_pick"));`)); assert.equal(m.slot, fx.to);
    assert.equal(php(`echo ArchGTi\\Panel2\\Pickup::used("${fx.day}","${fx.from}");`), '0', 'vaga antiga não liberada'); assert.equal(php(`echo ArchGTi\\Panel2\\Pickup::used("${fx.day}","${fx.to}");`), '1');
  });
  await step(`${label}: outro cliente não vê nem acessa o formulário do pedido`, async () => {
    const c2 = await b.newContext({ viewport: vp, locale: 'pt-BR' }); const q = await c2.newPage(); q.setDefaultTimeout(12000);
    await login(q, 'lab_cli_b'); await q.goto(fx.url, { waitUntil: 'networkidle' }); assert.equal(await q.locator('.ag-pick-account').count(), 0); await c2.close();
  });
  await ctx.close();
}
await b.close(); php(`foreach(wc_get_orders(["limit"=>-1,"return"=>"ids"]) as $i) wc_get_order($i)->delete(true);`); console.log(fails ? fails + ' falha(s)' : 'todos ok'); process.exit(fails ? 1 : 0);
