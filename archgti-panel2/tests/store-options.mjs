/* MUNDO-145: opções do WooCommerce sem tela própria: salvar, recarregar, desfazer e recusar inválido. Só laboratório. */
import assert from 'node:assert';
import { Client } from './client.mjs';
const c = await new Client().login('admin'); let fail = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fail++; console.log('FALHA', n, e.message.slice(0, 200)); } };
const get = async (id) => (await c.api('/settings/' + id)).data;
const put = (id, d, values) => c.api('/settings/' + id, 'PUT', { values, revision: d.revision });
for (const [id, key, next] of [['config-email-aparencia', 'woocommerce_email_reply_to_name', 'QA Responder'], ['config-pdv', 'woocommerce_pos_store_name', 'QA Balcão'], ['config-loja-extras', 'woocommerce_notify_backorder', null]]) {
  await t(id + ': salvar, recarregar e desfazer', async () => {
    const a = await get(id); assert.ok(a.fields.length > 1, 'sem campos');
    const same = await put(id, a, a.values); assert.equal(same.status, 200, JSON.stringify(same.data).slice(0, 150)); assert.deepEqual((await get(id)).values, a.values, 'salvar sem mudar alterou valores');
    const value = next ?? !a.values[key]; let b = await get(id); const r = await put(id, b, { ...b.values, [key]: value }); assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 150));
    b = await get(id); assert.equal(b.values[key], value); const u = await put(id, b, a.values); assert.equal(u.status, 200); assert.deepEqual((await get(id)).values, a.values);
  });
}
await t('e-mail inválido é recusado sem gravar nada', async () => {
  const a = await get('config-pdv'); const r = await put('config-pdv', a, { ...a.values, woocommerce_pos_store_name: 'Parcial', woocommerce_pos_store_email: 'não-é-email' }); assert.ok(r.status >= 400, 'aceitou ' + r.status); assert.deepEqual((await get('config-pdv')).values, a.values);
});
await t('simulador sem o plugin não quebra', async () => { const a = await c.api('/settings/config-simulador-frete'); assert.equal(a.status, 200); });
await t('cliente não acessa', async () => { const other = await new Client().login('cliente'); assert.ok((await other.api('/settings/config-pdv')).status >= 401); });
console.log(fail ? 'falhou' : 'todos ok'); process.exit(fail ? 1 : 0);
