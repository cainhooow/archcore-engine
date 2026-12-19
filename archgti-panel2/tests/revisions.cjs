/* MUNDO-139: histórico de páginas no navegador (laboratório; apaga o que cria): node tests/revisions.cjs */
const path = require('path'), assert = require('assert'); const ROOT = path.resolve(__dirname, '..');
const { chromium, devices } = require(path.join(ROOT, 'web/node_modules/@playwright/test'));
(async () => {
  const { Client, URL_ } = await import(path.join(ROOT, 'tests/client.mjs')); const c = await new Client().login('admin'); const u = new URL(URL_);
  const get = async (p) => (await c.api(p)).data;
  const stamp = Date.now(); const made = await c.api('/r/paginas', 'POST', { values: { title: 'QA Revisão ' + stamp + ' V1', content: '<p>Corpo um</p>', status: 'draft' } }); assert.equal(made.status, 200, JSON.stringify(made.data).slice(0, 200)); const id = made.data.id;
  const edit = async (title, content) => { const cur = await get(`/r/paginas/${id}`); const r = await c.api(`/r/paginas/${id}`, 'PUT', { values: { title, content }, revision: cur.revision }); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 200)); };
  await edit('QA Revisão ' + stamp + ' V2', '<p>Corpo dois</p>'); await edit('QA Revisão ' + stamp + ' V3', '<p>Corpo três</p>');
  const b = await chromium.launch(); let ok = 0, fail = 0;
  for (const [name, opt] of [['desktop', { viewport: { width: 1366, height: 900 } }], ['celular', devices['Pixel 7']]]) {
    const x = await b.newContext({ ...opt, locale: 'pt-BR' }); await x.addCookies([...c.jar.values()].map((k) => ({ name: k.name, value: k.value, domain: u.hostname, path: k.path })));
    const p = await x.newPage(); p.setDefaultTimeout(12000); const errors = []; p.on('pageerror', (e) => errors.push(e.message));
    const t = async (n, f) => { try { await f(); ok++; console.log('ok  ', name, n); } catch (e) { fail++; console.log('FALHA', name, n, String(e.stack||e.message).split('\n').slice(0, 4).join(' | ')); } };
    const open = async () => { await p.goto(`${URL_}/dashboard/paginas/${id}`, { waitUntil: 'networkidle' }); await p.getByRole('button', { name: 'Revisões' }).click(); await p.getByRole('dialog').waitFor(); };
    const titleNow = async () => (await get(`/r/paginas/${id}`)).values.title;
    await t('compara a versão atual com uma revisão', async () => {
      await open(); const sel = p.getByLabel('Versão para comparar'); await sel.waitFor(); await p.waitForFunction(() => document.querySelectorAll('dialog select option, [role=dialog] select option').length >= 3); const opts = await sel.locator('option').allTextContents(); assert.ok(opts.length >= 3, opts.join('|'));
      await sel.selectOption({ index: opts.length - 1 }); await p.getByText(/Título · alterado|Conteúdo · alterado/).first().waitFor(); assert.ok(await p.getByText('Na revisão').first().isVisible());
    });
    await t('cancelar não altera nada', async () => {
      const before = await titleNow(); await p.getByRole('button', { name: 'Restaurar esta revisão' }).click(); await p.getByRole('button', { name: 'Cancelar' }).click(); assert.equal(await titleNow(), before);
    });
    await t('restaurar com confirmação, recarregar e desfazer', async () => {
      const v3 = await titleNow(); assert.match(v3, /V3$/);
      await p.getByRole('button', { name: 'Restaurar esta revisão' }).click(); await p.getByRole('button', { name: 'Confirmar restauração' }).click(); await p.getByText('Revisão restaurada.').waitFor();
      const restored = await titleNow(); assert.notEqual(restored, v3, 'não restaurou');
      await p.reload({ waitUntil: 'networkidle' }); assert.equal(await titleNow(), restored);
      // desfazer: a versão anterior à restauração foi guardada como revisão; restaurá-la devolve o título V3
      await p.getByRole('button', { name: 'Revisões' }).click(); await p.getByRole('dialog').waitFor();
      const sel = p.getByLabel('Versão para comparar'); await sel.waitFor(); await p.waitForFunction(() => document.querySelectorAll('dialog select option, [role=dialog] select option').length >= 3); const texts = await sel.locator('option').allTextContents();
      let back = -1; for (let i = 1; i < texts.length; i++) { await sel.selectOption({ index: i }); await p.getByText(/Título · /).first().waitFor(); const t3 = await p.locator('details').first().innerText(); if (t3.includes('V3')) { back = i; break; } }
      assert.ok(back > 0, 'a versão anterior não está no histórico');
      await p.getByRole('button', { name: 'Restaurar esta revisão' }).click(); await p.getByRole('button', { name: 'Confirmar restauração' }).click(); await p.getByText('Revisão restaurada.').waitFor(); assert.equal(await titleNow(), v3);
    });
    await t('sem erros de página', async () => { assert.equal(errors.length, 0, errors.join('|')); });
    await x.close();
  }
  await b.close();
  const gerente = await new Client().login('cliente'); const denied = await gerente.api(`/r/paginas/${id}/revisoes`); console.log(denied.status === 200 ? 'FALHA cliente vê revisões' : 'ok   permissão negada (' + denied.status + ')'); if (denied.status === 200) fail++;
  { // outro objeto, conflito e confirmação (API)
    const a = (await c.api('/r/paginas', 'POST', { values: { title: 'QA A ' + stamp, content: '<p>a</p>', status: 'draft' } })).data.id, o = (await c.api('/r/paginas', 'POST', { values: { title: 'QA B ' + stamp, content: '<p>b</p>', status: 'draft' } })).data.id;
    for (const [i, t] of [[a, 'A2'], [o, 'B2']]) { const cur = await get(`/r/paginas/${i}`); await c.api(`/r/paginas/${i}`, 'PUT', { values: { title: t }, revision: cur.revision }); }
    const ho = await get(`/r/paginas/${o}/revisoes?revision=0`), revO = ho.items[0].id;
    const cross = await c.api(`/r/paginas/${a}/revisoes?revision=${revO}`); console.log(cross.status === 404 ? 'ok   revisão de outro objeto é recusada' : 'FALHA revisão de outro objeto (' + cross.status + ')'); if (cross.status !== 404) fail++;
    const ha = await get(`/r/paginas/${a}/revisoes?revision=0`), sel = await get(`/r/paginas/${a}/revisoes?revision=${ha.items[0].id}`);
    const noConfirm = await c.api(`/r/paginas/${a}/revisoes`, 'POST', { revision: ha.items[0].id, version: sel.version, selectedVersion: sel.selectedVersion }); console.log(noConfirm.status === 428 ? 'ok   sem confirmação não restaura' : 'FALHA confirmação (' + noConfirm.status + ')'); if (noConfirm.status !== 428) fail++;
    const cur = await get(`/r/paginas/${a}`); await c.api(`/r/paginas/${a}`, 'PUT', { values: { title: 'A3' }, revision: cur.revision });
    const stale = await c.api(`/r/paginas/${a}/revisoes`, 'POST', { revision: ha.items[0].id, version: sel.version, selectedVersion: sel.selectedVersion, confirm: true }); console.log(stale.status === 409 ? 'ok   conteúdo mudou: pede reabrir a comparação' : 'FALHA conflito (' + stale.status + ')'); if (stale.status !== 409) fail++;
    for (const i of [a, o]) await c.api(`/r/paginas/${i}`, 'DELETE');
  }
  const anon = await new Client().api(`/r/paginas/${id}/revisoes`); assert.equal(anon.status, 401);
  await c.api(`/r/paginas/${id}`, 'DELETE'); console.log(fail ? fail + ' falha(s)' : 'todos ok'); process.exit(fail ? 1 : 0);
})();
