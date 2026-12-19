/* MUNDO-139/145: revisões de conteúdo e países de venda/entrega. Cria e remove os próprios dados. */
import assert from 'node:assert/strict';
import { Client } from './client.mjs';
const c = await new Client().login('admin'), anon = new Client();
let ok = 0, fail = 0;
const t = async (n, f) => { try { await f(); ok++; console.log('ok   ', n); } catch (e) { fail++; console.log('FALHA', n, String(e.message).split('\n')[0]); } };
const made = [];
const create = async (title) => { const r = await c.api('/r/posts', 'POST', { values: { title, content: 'primeira versão', status: 'draft' } }); assert.equal(r.status, 200, JSON.stringify(r.data)); made.push(r.data.id); return r.data.id; };
const edit = async (id, content) => { const cur = (await c.api('/r/posts/' + id)).data; const r = await c.api('/r/posts/' + id, 'PUT', { values: { content }, revision: cur.revision }); assert.equal(r.status, 200, JSON.stringify(r.data)); };
let id, other, hist, sel, body;
await t('histórico lista e compara revisões', async () => {
  id = await create('QA revisões'); await edit(id, 'segunda versão'); await edit(id, 'terceira versão');
  hist = (await c.api('/r/posts/' + id + '/revisoes?page=1&revision=0')).data; assert(hist.items.length >= 2, JSON.stringify(hist));
  for (const item of hist.items) { const d = (await c.api(`/r/posts/${id}/revisoes?revision=${item.id}`)).data; if (d.selected.content.includes('segunda')) { sel = d; body = { revision: item.id, version: d.version, selectedVersion: d.selectedVersion, confirm: true }; } }
  assert(sel && sel.current.content.includes('terceira'));
});
await t('anônimo não lê nem restaura', async () => { assert([401, 403].includes((await anon.api('/r/posts/' + id + '/revisoes')).status)); assert([401, 403].includes((await anon.api('/r/posts/' + id + '/revisoes', 'POST', body)).status)); });
await t('restauração exige confirmação e versão atual', async () => {
  assert.equal((await c.api('/r/posts/' + id + '/revisoes', 'POST', { ...body, confirm: false })).status, 428);
  assert.equal((await c.api('/r/posts/' + id + '/revisoes', 'POST', { ...body, version: 'x' })).status, 409);
});
await t('revisão de outro conteúdo é recusada', async () => { other = await create('QA outro'); assert.equal((await c.api('/r/posts/' + other + '/revisoes?revision=' + body.revision)).status, 404); assert.equal((await c.api('/r/paginas/' + id + '/revisoes')).status, 404); });
await t('restaura e preserva a versão anterior no histórico', async () => {
  const r = await c.api('/r/posts/' + id + '/revisoes', 'POST', body); assert.equal(r.status, 200, JSON.stringify(r.data));
  assert((await c.api('/r/posts/' + id)).data.values.content.includes('segunda'));
  const after = (await c.api('/r/posts/' + id + '/revisoes')).data; let kept = false;
  for (const item of after.items) kept ||= (await c.api(`/r/posts/${id}/revisoes?revision=${item.id}`)).data.selected.content.includes('terceira');
  assert(kept);
});
for (const [screen, mode, extra] of [['config-loja', 'allowed', {}], ['config-moeda', 'selling', { shipping: '' }]]) {
  await t(screen + ': país obrigatório quando "só escolhidos" e gravação nos dois sentidos', async () => {
    const get = async () => (await c.api('/settings/' + screen)).data;
    const before = await get(); const put = async (values) => c.api('/settings/' + screen, 'PUT', { values, revision: (await get()).revision });
    const bad = await put({ ...extra, [mode]: 'specific', specific: [] }); assert.equal(bad.status, 422, JSON.stringify(bad.data));
    const good = await put({ ...extra, [mode]: 'specific', specific: ['BR'] }); assert.equal(good.status, 200, JSON.stringify(good.data));
    assert.deepEqual((await get()).values.specific, ['BR']);
    const keys = [mode, 'specific', ...Object.keys(extra)];
    const back = await put(Object.fromEntries(keys.map((k) => [k, before.values[k]]))); assert.equal(back.status, 200, JSON.stringify(back.data));
  });
}
await t('estoque e downloads: gravar, recarregar, desfazer e rejeitar sem alteração parcial', async () => {
  for (const [screen, values] of [['config-estoque', { hold: '45', format: 'low_amount', mail_to: 'a@example.com, b@example.com' }], ['config-downloads', { inline: true }], ['config-loja', { sequential: true }]]) {
    const get = async () => (await c.api('/settings/' + screen)).data; const before = await get();
    const put = async (v) => c.api('/settings/' + screen, 'PUT', { values: v, revision: (await get()).revision });
    const r = await put(values); assert.equal(r.status, 200, JSON.stringify(r.data)); const now = (await get()).values;
    for (const k in values) assert.equal(String(now[k]), String(values[k]), screen + ' ' + k);
    if (screen === 'config-estoque') { assert.equal((await put({ mail_to: 'errado', hold: '99' })).status, 422); assert.equal((await get()).values.hold, '45'); }
    const back = await put(Object.fromEntries(Object.keys(values).map((k) => [k, before.values[k]]))); assert.equal(back.status, 200, JSON.stringify(back.data));
    assert([401, 403].includes((await anon.api('/settings/' + screen, 'PUT', { values })).status));
  }
});
for (const x of made) await c.api('/r/posts/' + x + '?confirm=1', 'DELETE');
console.log(ok + ' ok, ' + fail + ' falhas'); process.exit(fail ? 1 : 0);
