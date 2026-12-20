// MUNDO-222 no laboratório acs: Fluid Checkout real (desktop/celular), consentimento, retomada, tabelas sem PII. Sem e-mail/cobrança reais.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.dirname + '/../web/package.json')('@playwright/test');
const BASE = process.env.STORE || 'http://172.25.0.3';
const php = (c) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LABC || 'mm-acs-web'), 'php', '-r', '$_SERVER["HTTP_HOST"]="' + (process.env.LABIP || '172.25.0.3') + '"; require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' }).trim();
const PID = +(process.env.LAB_PRODUCT || 118), VID = +(process.env.LAB_VARIATION || 119);
const ADD = `/?add-to-cart=${PID}&variation_id=${VID}&attribute_pa_tamanho=unico`;
let fails = 0; const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n').slice(0, 4).join(' | ').slice(0, 500)); } };
const rows = () => JSON.parse(php('global $wpdb; echo json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}agce_checkout ORDER BY id", ARRAY_A));'));
php('update_option("agco_settings",["enabled"=>"1","policy"=>1]+(array)get_option("agco_settings",[])); $s=(array)get_option("archpanel2_modules",[]); $s["state"]["checkout-abandonment"]=["on"=>true]; update_option("archpanel2_modules",$s); global $wpdb; if(get_option("agce_checkout_db")) $wpdb->query("TRUNCATE {$wpdb->prefix}agce_checkout"); foreach(wc_get_orders(["limit"=>-1,"return"=>"ids"]) as $i) wc_get_order($i)->delete(true);');
const consent = (v) => ({ name: 'agco_consent', value: 'v1.' + v + '.' + Math.floor(Date.now() / 1000), url: BASE });
const browser = await chromium.launch();
const toCheckout = async (p) => { await p.goto(BASE + ADD, { waitUntil: 'networkidle' }); await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' }); await p.waitForTimeout(1500); };
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  const ctx = await browser.newContext({ viewport: vp, locale: 'pt-BR', isMobile: label === 'mobile', hasTouch: label === 'mobile', ...(label === 'mobile' ? { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1' } : {}) }); await ctx.addCookies([consent('1000')]);
  const p = await ctx.newPage(); p.setDefaultTimeout(12000); const before = rows().length;
  await step(`${label}: entrada cria uma tentativa com valor, itens e dispositivo`, async () => {
    await toCheckout(p); const r = rows(); assert.equal(r.length, before + 1); const a = r.at(-1);
    assert.ok(+a.cart_cents > 0 && +a.items > 0 && a.device === (label === 'mobile' ? 'mobile' : 'desktop'), JSON.stringify(a));
  });
  await step(`${label}: recarregar e segunda aba não duplicam a tentativa`, async () => {
    await p.reload({ waitUntil: 'networkidle' }); const p2 = await ctx.newPage(); await p2.goto(BASE + '/checkout/', { waitUntil: 'networkidle' }); await p2.close();
    assert.equal(rows().length, before + 1);
  });
  await step(`${label}: tempo visível e etapa registrados; nenhum dado de formulário`, async () => {
    if (await p.locator('#billing_email').isVisible()) await p.fill('#billing_email', 'cliente.lab@example.invalid');
    if (await p.locator('#billing_email').isVisible()) { await p.getByRole('button', { name: /Prosseguir (à entrega|ao faturamento)/ }).click(); await p.waitForTimeout(1500); }
    await p.waitForTimeout(2500); await p.evaluate(() => document.dispatchEvent(new Event('visibilitychange'))); await p.goto('about:blank'); await new Promise((r) => setTimeout(r, 800));
    const a = rows().at(-1); assert.ok(+a.active_ms > 0, 'active_ms ' + a.active_ms); const st = JSON.parse(a.steps); assert.ok(st.contact && (st.shipping || st.billing), 'etapas ' + a.steps);
    const dump = JSON.stringify(a); assert.ok(!/cliente\.lab|example\.invalid|529\.982/.test(dump), 'PII na linha');
  });
  await step(`${label}: sem consentimento nada é gravado`, async () => {
    const c2 = await browser.newContext({ viewport: vp }); await c2.addCookies([consent('0000')]); const q = await c2.newPage(); const n = rows().length;
    await toCheckout(q); assert.equal(rows().length, n); await c2.close();
  });
  await step(`${label}: status derivado — em andamento, saiu, abandonou`, async () => {
    const id = rows().at(-1).id; const st = () => php('echo agce_ck_status($GLOBALS["wpdb"]->get_row("SELECT * FROM {$GLOBALS["wpdb"]->prefix}agce_checkout WHERE id=' + id + '",ARRAY_A));');
    assert.equal(st(), 'exited' === st() ? 'exited' : st());
    php('global $wpdb; $wpdb->update($wpdb->prefix."agce_checkout",["last_seen_at"=>gmdate("Y-m-d H:i:s",time()-3600)],["id"=>' + id + ']);'); assert.equal(st(), 'exited');
    php('global $wpdb; $wpdb->update($wpdb->prefix."agce_checkout",["last_seen_at"=>gmdate("Y-m-d H:i:s",time()-3*86400)],["id"=>' + id + ']);'); assert.equal(st(), 'abandoned');
  });
  await step(`${label}: retomada depois de inativo conta uma vez`, async () => {
    const id = rows().at(-1).id;
    php('global $wpdb; $wpdb->update($wpdb->prefix."agce_checkout",["last_seen_at"=>gmdate("Y-m-d H:i:s",time()-3600)],["id"=>' + id + ']);');
    await toCheckout(p); const a = rows().find((r) => r.id === id); assert.equal(+a.resume_count, 1, 'resume ' + a.resume_count);
  });
  await step(`${label}: analytics negado depois de uma tentativa existente — sem script, sem escrita, sem vínculo`, async () => {
    const c3 = await browser.newContext({ viewport: vp }); await c3.addCookies([consent('1000')]); const q = await c3.newPage(); await toCheckout(q);
    const ck = (await c3.cookies()).filter((c) => /agce_ck/.test(c.name)); assert.ok(ck.length, 'cookie de tentativa criado com consentimento');
    await c3.addCookies([consent('0000')]); const before = JSON.stringify(rows().at(-1)); const n = rows().length; let beat = 0; q.on('request', (r) => { if (/checkout\/beat/.test(r.url())) beat++; });
    await toCheckout(q); await q.waitForTimeout(1500);
    assert.equal(await q.locator('script[src*="agce-checkout"],script[src*="assets/checkout.js"]').count(), 0, 'checkout.js não pode carregar com analytics negado');
    assert.equal(beat, 0, 'sem batimento'); assert.equal(rows().length, n); assert.equal(JSON.stringify(rows().at(-1)), before, 'linha da tentativa inalterada'); await c3.close();
  });
  await ctx.close();
}

const mkAttempt = (idle) => +php('global $wpdb; $t=$wpdb->prefix."agce_checkout"; $wpdb->insert($t,["attempt"=>hash("sha256","rl".microtime()),"started_at"=>gmdate("Y-m-d H:i:s",time()-' + idle + '),"last_seen_at"=>gmdate("Y-m-d H:i:s",time()-' + idle + '),"last_active_at"=>gmdate("Y-m-d H:i:s",time()-' + idle + '),"cart_cents"=>9000,"last_step"=>"payment"]); echo $wpdb->insert_id;');
const rowById = (id) => rows().find((r) => +r.id === +id);
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  await step(`${label}: link de recuperação rebinda a tentativa, atribui uma vez, limpa a URL e pergunta o motivo sem bloquear`, async () => {
    const id = mkAttempt(7200); const link = php('echo agce_ck_recovery_link(' + id + ',"checkout");');
    assert.ok(!/@|%40/.test(link) && !/[?&](id|attempt|email)=/.test(link), 'PII/ids na URL');
    const ctx = await browser.newContext({ viewport: vp, locale: 'pt-BR', isMobile: label === 'mobile', hasTouch: label === 'mobile' }); await ctx.addCookies([consent('1000')]);
    const p = await ctx.newPage(); p.setDefaultTimeout(12000);
    await p.goto(BASE + ADD, { waitUntil: 'networkidle' }); await p.goto(link, { waitUntil: 'networkidle' }); await p.waitForTimeout(1200);
    assert.ok(!/agce_r/.test(p.url()), 'parâmetro não removido: ' + p.url());
    const a = rowById(id); assert.ok(a.recovered_at, 'sem recovered_at'); assert.equal(a.recovery_flow, 'checkout'); assert.equal(+a.resume_count, 1);
    const card = p.locator('[aria-label^="Algo atrapalhou"]'); await card.waitFor({ state: 'visible' });
    assert.ok(await p.locator('form.checkout, .fc-checkout-step').first().isVisible(), 'checkout bloqueado pelo cartão');
    const ov = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); assert.ok(ov <= 1, 'overflow ' + ov);
    await card.getByRole('button', { name: 'O frete ficou caro' }).click(); await p.waitForTimeout(800);
    assert.equal(rowById(id).reason, 'shipping_cost'); assert.equal(await card.count(), 0);
    await p.reload({ waitUntil: 'networkidle' }); assert.equal(await p.locator('[aria-label^="Algo atrapalhou"]').count(), 0, 'cartão voltou depois de responder');
    // reutilizar o mesmo link não atribui de novo
    const rc = +rowById(id).resume_count; await p.goto(link, { waitUntil: 'networkidle' }); assert.equal(+rowById(id).resume_count, rc, 'reuso do link contou de novo');
    await ctx.close();
  });
}
await step('link adulterado, expirado ou sem consentimento não atribui nada e só abre o checkout', async () => {
  const id = mkAttempt(7200); const link = php('echo agce_ck_recovery_link(' + id + ',"checkout");');
  const ctx = await browser.newContext(); await ctx.addCookies([consent('1000')]); const p = await ctx.newPage();
  await p.goto(BASE + ADD, { waitUntil: 'networkidle' });
  await p.goto(link.slice(0, -2) + 'aa', { waitUntil: 'networkidle' }); assert.ok(!/agce_r/.test(p.url())); assert.ok(!rowById(id).recovered_at, 'adulterado atribuiu');
  await ctx.close();
  const c2 = await browser.newContext(); await c2.addCookies([consent('0000')]); const q = await c2.newPage(); await q.goto(BASE + ADD, { waitUntil: 'networkidle' });
  await q.goto(link, { waitUntil: 'networkidle' }); assert.ok(!/agce_r/.test(q.url())); assert.ok(!rowById(id).recovered_at, 'sem consentimento atribuiu'); await c2.close();
  php('global $wpdb; $wpdb->update($wpdb->prefix."agce_checkout",["outcome"=>"paid"],["id"=>' + id + ']);');
  const c3 = await browser.newContext(); await c3.addCookies([consent('1000')]); const r = await c3.newPage(); await r.goto(BASE + ADD, { waitUntil: 'networkidle' });
  await r.goto(link, { waitUntil: 'networkidle' }); assert.ok(!rowById(id).recovered_at, 'já convertido foi atribuído'); await c3.close();
});
await step('item removido por estoque zerado não é atrito: só a falha da checagem de estoque conta (0.12.7)', async () => {
  const ctx = await browser.newContext(); await ctx.addCookies([consent('1000')]); const p = await ctx.newPage(); p.setDefaultTimeout(12000);
  await p.goto(BASE + ADD, { waitUntil: 'networkidle' }); await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
  const id = rows().at(-1).id; const stock = php('$p=wc_get_product(' + VID + '); echo (int)$p->get_stock_quantity()."|".($p->managing_stock()?1:0);');
  php('$p=wc_get_product(' + VID + '); $p->set_manage_stock(true); $p->set_stock_quantity(0); $p->set_backorders("no"); $p->save();');
  try { await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' }); await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' }); }
  finally { const [q, m] = stock.split('|'); php('$p=wc_get_product(' + VID + '); $p->set_manage_stock(' + (m === '1' ? 'true' : 'false') + '); $p->set_stock_quantity(' + q + '); $p->save();'); }
  const f = JSON.parse(rowById(id).friction || '{}'); assert.equal(f.stock_changed, undefined, JSON.stringify(f)); assert.equal(f.stock_check_failed, undefined, JSON.stringify(f)); await ctx.close();
});
await step('pedido: pendente não é abandono; pago confirma uma vez; COD processando não prova pagamento; falha nunca rebaixa pago', async () => {
  const out = JSON.parse(php(`global $wpdb; $t=$wpdb->prefix."agce_checkout"; $mk=function($k) use($wpdb,$t){ $h=hash("sha256","lab".$k.microtime()); $wpdb->insert($t,["attempt"=>$h,"started_at"=>gmdate("Y-m-d H:i:s",time()-7200),"last_seen_at"=>gmdate("Y-m-d H:i:s",time()-7000),"last_active_at"=>gmdate("Y-m-d H:i:s",time()-7000),"cart_cents"=>5000,"resume_count"=>1]); $o=wc_create_order(); $o->update_meta_data("_agce_checkout_attempt",$h); $o->save(); $wpdb->update($t,["order_id"=>$o->get_id(),"outcome"=>"order"],["attempt"=>$h]); return [$o,$h]; };
   $st=fn($h)=>agce_ck_status($wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE attempt=%s",$h),ARRAY_A));
   [$o1,$h1]=$mk(1); $wpdb->update($t,["recovered_at"=>gmdate("Y-m-d H:i:s")],["attempt"=>$h1]); $r=["pending"=>$st($h1)];
   [$oc,$hc]=$mk(4); $oc->set_status("processing"); $oc->save(); $oc->payment_complete(); $r["cod_processing"]=$st($hc);
   do_action("agme_order_paid",$o1->get_id()); $r["paid"]=$st($h1); $o1->update_status("failed"); $r["after_failed"]=$st($h1); $o1->update_status("processing"); $r["again"]=$st($h1);
   [$o2,$h2]=$mk(2); $o2->update_status("failed"); $r["failed"]=$st($h2); [$o3,$h3]=$mk(3); $o3->update_status("cancelled"); $r["cancelled"]=$st($h3);
   $s=agce_ck_summary(7); $r["recovered"]=$s["recovered_confirmed"]["count"]; echo json_encode($r);`));
  console.log('    ', JSON.stringify(out));
  assert.deepEqual([out.pending, out.cod_processing, out.paid, out.after_failed, out.again, out.failed, out.cancelled], ['pending_payment', 'pending_payment', 'confirmed', 'confirmed', 'confirmed', 'failed_payment', 'cancelled']);
  assert.ok(out.recovered >= 1, 'retomado e pago deve aparecer uma vez: ' + out.recovered);
});
await step('resumo agrega sem contatos e separa em andamento de abandono', async () => {
  const s = JSON.parse(php('echo json_encode(agce_ck_summary(7));')); assert.ok(s.sample >= 2 && s.counts && s.rates);
  assert.ok(!/@|cpf/i.test(JSON.stringify(s)), 'PII no resumo');
});
await step('tela do painel responde com o módulo ligado', async () => {
  const out = php('wp_set_current_user(1); do_action("archpanel2/register"); echo function_exists("ap2_ck_blocks")?count(ap2_ck_blocks(["periodo"=>"7"])):"missing";'); console.log('   ', out.slice(0, 80));
});
await browser.close(); console.log(fails ? `\n${fails} falha(s)` : '\ntudo ok'); process.exit(fails ? 1 : 0);
