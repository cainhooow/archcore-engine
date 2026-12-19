// Fluxo real do cliente na /track/ da loja (tema real do Core), desktop e celular. Lab acs (sem pedidos reais, e-mails .invalid).
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.dirname + '/../web/package.json')('@playwright/test');
const BASE = process.env.STORE || 'http://172.25.0.3', OUT = process.env.OUT || '/tmp/claude-1000/track'; fs.mkdirSync(OUT, { recursive: true });
const php = (c) => execFileSync('docker', ['exec', '-u', 'www-data', 'mm-acs-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' }).trim();
php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_transient%ap2_trk_%\'");');
const fx = JSON.parse(php('$o=wc_get_orders(["limit"=>1])[0]; echo json_encode(["id"=>$o->get_id(),"code"=>ArchGTi\\Panel2\\Tracking::code($o),"mail"=>$o->get_billing_email()]);'));
php(`$o=wc_get_order(${fx.id}); ArchGTi\\Panel2\\Tracking::add($o,"preparing","system"); ArchGTi\\Panel2\\Tracking::add($o,"shipped","system"); `);
const b = await chromium.launch(); let fails = 0;
const step = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, String(e.message).split('\n').slice(0, 4).join(' | ').slice(0, 500)); } };
for (const [label, vp] of [['desktop', { width: 1366, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  const ctx = await b.newContext({ viewport: vp, locale: 'pt-BR' }); const p = await ctx.newPage(); p.setDefaultTimeout(9000); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
  await step(`${label}: página mostra formulário do tema, sem marcas do ArchPanel`, async () => {
    const r = await p.goto(BASE + '/track/'); assert.equal(r.status(), 200);
    await p.locator('input[name=ac_code]').waitFor(); const html = await p.content(); assert.ok(!/archpanel|ap2-/i.test(html.replace(/ap2_/g, '')), 'marca do painel na página');
    
    await p.screenshot({ path: `${OUT}/track-form-${label}.png`, fullPage: true });
  });
  await step(`${label}: código errado → mensagem neutra, sem vazar existência`, async () => {
    await p.fill('input[name=ac_code]', 'MM-AAAAA-BBBBB'); await p.locator('.ac-track__form button').click(); await p.locator('.ac-track__form').waitFor();
    const t = (await p.locator('main, body').first().innerText()); assert.match(t, /não encontr|conferir|verifi/i); assert.ok(!t.includes(fx.mail));
    await p.screenshot({ path: `${OUT}/track-erro-${label}.png`, fullPage: true });
  });
  await step(`${label}: código certo → linha do tempo; sem e-mail não expõe dados pessoais`, async () => {
    await p.goto(BASE + '/track/'); await p.fill('input[name=ac_code]', fx.code.toLowerCase()); await p.locator('.ac-track__form button').click(); await p.locator('.ac-tl').first().waitFor();
    const t = await p.locator('.ac-tl').first().innerText(); assert.match(t, /Em preparação/); assert.match(t, /Enviado à transportadora/); const body = await p.locator('body').innerText();
    assert.ok(!body.includes(fx.mail) && !/cliente\.teste/.test(body), 'e-mail vazou'); await p.screenshot({ path: `${OUT}/track-timeline-${label}.png`, fullPage: true });
  });
  await step(`${label}: link por GET (?rastreio=) funciona e não é cacheável`, async () => {
    const r = await p.goto(BASE + '/track/?rastreio=' + fx.code); await p.locator('.ac-tl').first().waitFor(); assert.match(r.headers()['cache-control'] || '', /no-cache|no-store|private/i);
  });
  await step(`${label}: e-mail errado não libera dados pessoais`, async () => {
    await p.goto(BASE + '/track/'); await p.fill('input[name=ac_code]', fx.code); const m = p.locator('input[name=ac_mail]'); if (await m.count()) { await m.fill('outra.pessoa@example.invalid'); await p.locator('.ac-track__form button').click(); await p.locator('.ac-tl').first().waitFor(); const t = await p.locator('body').innerText(); assert.ok(!/Cliente\b/.test(t.replace(/Código[^\n]*/g, '')) , 'dado pessoal com e-mail errado'); }
  });
  assert.equal(errs.length, 0, 'erros JS: ' + errs.join(';')); await ctx.close();
}
await b.close(); console.log(fails ? fails + ' falha(s)' : 'todos ok'); process.exit(fails ? 1 : 0);
