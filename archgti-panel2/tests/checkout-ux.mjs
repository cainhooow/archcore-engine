// Fluid Checkout real (desktop e celular) com retirada agendada, preferências de entrega e reagendamento na Minha Conta.
// Laboratório acs (código real da loja). Horários/vagas SINTÉTICOS; pagamento offline do lab; nenhum e-mail ou cobrança reais.
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.dirname + '/../web/package.json')('@playwright/test');
const BASE = process.env.STORE || 'http://172.25.0.3', OUT = process.env.OUT || '/tmp/claude-1000/ckux'; fs.mkdirSync(OUT, { recursive: true });
const php = (c) => execFileSync('docker', ['exec', '-u', 'www-data', '-e', 'LAB_HOST=172.25.0.3', (process.env.LABC || 'mm-acs-web'), 'php', '-r', '$_SERVER["HTTP_HOST"]="' + (process.env.LABIP || '172.25.0.3') + '"; require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' }).trim();
const ADD = '/?add-to-cart=118&variation_id=119&attribute_pa_tamanho=unico';
let fails = 0; const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n').slice(0, 5).join(' | ').slice(0, 600)); } };
const lastOrder = () => JSON.parse(php('$o=wc_get_orders(["limit"=>1,"orderby"=>"id","order"=>"DESC"])[0] ?? null; echo json_encode($o?["id"=>$o->get_id(),"pick"=>$o->get_meta("_ag_pick"),"pref"=>$o->get_meta("_ag_deliv_pref"),"status"=>$o->get_status(),"ship"=>array_map(fn($m)=>$m->get_method_id(),array_values($o->get_shipping_methods())),"events"=>array_column((array)ArchGTi\\Panel2\\Tracking::events($o),"type")]:null);') || 'null');
async function toShipping(p, vp) {
  await p.goto(BASE + ADD, { waitUntil: 'networkidle' }); await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
  if (await p.locator('#billing_email').isVisible()) { await p.fill('#billing_email', 'cliente.lab@example.invalid'); await p.getByRole('button', { name: /Prosseguir à entrega/ }).click(); }
  await p.locator('[name=shipping_first_name]').waitFor();
  const F = { shipping_first_name: 'Teste', shipping_last_name: 'Laboratorio', shipping_postcode: '11900-000', shipping_address_1: 'Rua Lab', shipping_city: 'Registro', shipping_number: '10' };
  for (const k in F) await p.fill('[name=' + k + ']', F[k]); await p.waitForTimeout(800);
  // Lab sem autocomplete de CEP: o Fluid Checkout só recalcula frete em 'change' real; dispara a atualização como o navegador faria ao sair do campo.
  await p.evaluate(() => window.jQuery(document.body).trigger('update_checkout')); await p.waitForTimeout(3500);
}
const method = async (p, key) => { await p.locator(`input[name^=shipping_method][value*=${key}]`).first().check({ force: true }); await p.waitForTimeout(1500); };
async function pay(p) {
  await p.getByRole('button', { name: /Prosseguir ao faturamento/ }).click(); await p.locator('[name=billing_persontype]').waitFor();
  await p.selectOption('[name=billing_persontype]', '1'); await p.waitForTimeout(600); await p.fill('[name=billing_cpf]', '529.982.247-25');
  await p.getByRole('button', { name: /Prosseguir ao pagamento/ }).click(); await p.locator('input[name=payment_method][value=cod]').waitFor({ state: 'attached' });
  await p.locator('input[name=payment_method][value=cod]').check({ force: true }); // único gateway do lab: o rádio fica oculto pelo Fluid Checkout
}
const browser = await chromium.launch();
for (const [label, vp, off] of [['desktop', { width: 1366, height: 900 }, 1], ['mobile', { width: 390, height: 844 }, 20]]) {
  php('$v=wc_get_product(119); $v->set_manage_stock(true); $v->set_stock_quantity(500); $v->set_stock_status("instock"); $v->save(); foreach(wc_get_orders(["limit"=>-1,"return"=>"ids"]) as $i) wc_get_order($i)->delete(true); global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%ap2_pk_%\'"); echo 1;');
  const ctx = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const p = await ctx.newPage(); p.setDefaultTimeout(12000);
  let slot;
  await step(`${label}: retirada → horário aparece junto às opções de entrega, obrigatório, sem "opcional"`, async () => {
    await toShipping(p, vp); await method(p, 'pickup');
    const f = p.locator('#ag_pick_slot_field'); await f.waitFor({ state: 'visible' });
    const t = await f.innerText(); assert.ok(!/opcional/i.test(t) && /\*/.test(t) && /Horário da retirada/.test(t), 'rótulo: ' + t);
    const yR = (await p.locator('input[name^=shipping_method][value*=pickup]').first().boundingBox()).y, yS = (await f.boundingBox()).y; assert.ok(yS > yR, 'horário acima das opções');
    assert.ok(!(await p.locator('#ag-pref-box').isVisible()), 'preferências de entrega aparecem na retirada');
    const opts = await p.$$eval('#ag_pick_slot option', (o) => o.map((x) => x.value).filter(Boolean)); assert.ok(opts.length > 3, 'sem horários'); slot = opts[off];
    await p.screenshot({ path: `${OUT}/pickup-${label}.png`, fullPage: true });
  });
  await step(`${label}: sem horário não finaliza e explica`, async () => {
    await pay(p); await p.locator('button[name=woocommerce_checkout_place_order]').click();
    await p.getByText(/Escolha um horário disponível para a retirada/).first().waitFor(); assert.equal(lastOrder(), null, 'pedido criado sem horário');
    await p.screenshot({ path: `${OUT}/pickup-erro-${label}.png`, fullPage: true });
  });
  await step(`${label}: com horário finaliza, reserva a vaga e registra o evento`, async () => {
    const c5 = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const p = await c5.newPage(); p.setDefaultTimeout(12000);
    await toShipping(p, vp); await method(p, 'pickup'); await p.selectOption('#ag_pick_slot', slot); await pay(p);
    await p.locator('button[name=woocommerce_checkout_place_order]').click(); await p.waitForURL(/order-received/, { timeout: 40000 });
    const o = lastOrder(); assert.equal(o.pick?.day + '|' + o.pick?.slot, slot); assert.ok(o.events.includes('pickup_scheduled'), JSON.stringify(o.events)); assert.deepEqual(o.pref ?? '', '');
    await p.screenshot({ path: `${OUT}/pedido-recebido-${label}.png`, fullPage: true }); await c5.close();
  });
  await step(`${label}: vaga lotada some da lista para o próximo cliente (capacidade 1)`, async () => {
    const c2 = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const q = await c2.newPage(); q.setDefaultTimeout(12000);
    await toShipping(q, vp); await method(q, 'pickup'); await q.locator('#ag_pick_slot_field').waitFor({ state: 'visible' });
    const opts = await q.$$eval('#ag_pick_slot option', (o) => o.map((x) => x.value)); assert.ok(!opts.includes(slot), 'horário lotado ainda oferecido'); await c2.close();
  });
  await step(`${label}: entrega da loja → preferências visíveis e gravadas; horário de retirada some`, async () => {
    const c3 = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const q = await c3.newPage(); q.setDefaultTimeout(12000);
    await toShipping(q, vp); await method(q, 'motorista');
    await q.locator('#ag-pref-box').waitFor({ state: 'visible' }); assert.ok(!(await q.locator('#ag_pick_slot_field').isVisible()), 'horário de retirada aparece na entrega');
    await q.selectOption('#ag_pref_day', 'seg'); await q.selectOption('#ag_pref_slot', 'tarde'); await q.selectOption('#ag_pref_when', 'avisar'); await q.fill('#ag_pref_note', 'Portão azul');
    await q.screenshot({ path: `${OUT}/prefs-${label}.png`, fullPage: true });
    await pay(q); await q.locator('button[name=woocommerce_checkout_place_order]').click(); await q.waitForURL(/order-received/, { timeout: 40000 });
    const o = lastOrder(); assert.equal(o.pref?.day, 'seg'); assert.equal(o.pref?.slot, 'tarde'); assert.equal(o.pref?.note, 'Portão azul'); assert.ok(!o.pick); await c3.close();
  });
  await step(`${label}: frete comum não mostra retirada nem preferências`, async () => {
    const c4 = await browser.newContext({ viewport: vp, locale: 'pt-BR' }); const q = await c4.newPage(); q.setDefaultTimeout(12000);
    await toShipping(q, vp); await method(q, 'flat_rate'); assert.ok(!(await q.locator('#ag_pick_slot_field').isVisible()) && !(await q.locator('#ag-pref-box').isVisible())); await c4.close();
  });
  await ctx.close();
}
{ // Sem vagas informadas pelo lojista: retirada continua funcionando como antes (sem exigir horário); nada é inventado.
  php('update_option("ap2_pickup_capacity",0); echo 1;');
  const c6 = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'pt-BR' }); const p = await c6.newPage(); p.setDefaultTimeout(12000);
  await step('sem vagas configuradas: retirada não exige horário e o pedido finaliza', async () => {
    await toShipping(p, null); await method(p, 'pickup'); assert.equal(await p.locator('#ag_pick_slot_field').count(), 0, 'campo de horário aparece sem vagas');
    await pay(p); await p.locator('button[name=woocommerce_checkout_place_order]').click(); await p.waitForURL(/order-received/, { timeout: 40000 });
    const o = lastOrder(); assert.ok(o && !o.pick, 'reserva criada sem vagas');
  });
  await c6.close(); php('update_option("ap2_pickup_capacity",1); echo 1;');
}
await browser.close(); console.log(fails ? fails + ' falha(s)' : 'todos ok'); process.exit(fails ? 1 : 0);
