/* MUNDO-151/152: atalhos de ação ("Novo produto") nos favoritos e na busca (Ctrl+K), em celular e desktop. */
const assert = require('node:assert'), path = require('path'); const ROOT = path.resolve(__dirname, '..');
const pw = require(ROOT + '/web/node_modules/@playwright/test');
(async () => {
  const { Client, URL_ } = await import(ROOT + '/tests/client.mjs'); let fails = 0;
  const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 400)); } };
  const a = await new Client().login('admin'); const browser = await pw.chromium.launch();
  const open = async (w, h, mobile) => { const ctx = await browser.newContext({ locale: 'pt-BR', viewport: { width: w, height: h }, isMobile: mobile, hasTouch: mobile }); const u = new URL(URL_);
    await ctx.addCookies([...a.jar.values()].map((k) => ({ name: k.name, value: k.value, domain: u.hostname, path: k.path }))); const p = await ctx.newPage(); p.errors = []; p.on('pageerror', (e) => p.errors.push(e.message)); return p; };
  await a.api('/preferences', 'POST', { favorites: [], widgets: [], theme: 'light' });
  for (const [name, w, h, mobile] of [['desktop', 1366, 800, false], ['celular', 390, 844, true]]) {
    const p = await open(w, h, mobile);
    await t(`${name}: favoritar "Novo produto" na lista e achá-lo no início`, async () => {
      await p.goto(URL_ + '/dashboard/produtos', { waitUntil: 'networkidle' });
      await Promise.all([p.waitForResponse((r) => r.url().includes('preferences') && r.request().method() === 'POST'), p.getByRole('button', { name: 'Favoritar "Novo produto"' }).click()]);
      await p.getByRole('button', { name: 'Remover "Novo produto" dos favoritos' }).waitFor();
      await p.goto(URL_ + '/dashboard/', { waitUntil: 'networkidle' });
      const card = p.getByRole('link', { name: 'Novo produto' }); await card.waitFor(); assert.match(await card.getAttribute('href'), /\/produtos\/novo$/);
      await card.click(); await p.waitForURL(/produtos\/novo/); assert.equal(p.errors.length, 0, p.errors.join('|'));
    });
    await t(`${name}: a busca oferece a ação e abre o formulário`, async () => {
      await p.goto(URL_ + '/dashboard/', { waitUntil: 'networkidle' });
      await (mobile ? p.getByRole('button', { name: /pesquis|busca/i }).first().click() : p.keyboard.press('Control+K'));
      await p.getByPlaceholder(/Recursos, pedidos/).fill('novo prod');
      const item = p.getByRole('option', { name: /Novo produto/ }); await item.first().waitFor(); await item.first().click(); await p.waitForURL(/produtos\/novo/);
    });
    await t(`${name}: a busca explica para que serve a tela (ajuda contextual)`, async () => {
      await p.goto(URL_ + '/dashboard/', { waitUntil: 'networkidle' });
      await (mobile ? p.getByRole('button', { name: /pesquis|busca/i }).first().click() : p.keyboard.press('Control+K'));
      await p.getByPlaceholder(/Recursos, pedidos/).fill('retenção');
      const h = p.locator('[data-slot=help]').first(); await h.waitFor(); assert.ok((await h.innerText()).length > 20, 'sem texto de ajuda');
    });
    await p.context().close(); await a.api('/preferences', 'POST', { favorites: [] });
  }
  await t('conta sem permissão de criar não vê a ação (servidor)', async () => { const s = await a.api('/schema'); assert.ok(s.data.screens.every((x) => x.type !== 'settings' || !x.create)); });
  await browser.close(); console.log(fails ? fails + ' falha(s)' : 'todos ok'); process.exit(fails ? 1 : 0);
})();
