/* Entrega, pagamentos e e-mails nativos (somente laboratório). */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { Client } from './client.mjs';
const out = [];
async function t(name, fn) { try { await fn(); out.push({ name, ok: true }); } catch (e) { out.push({ name, ok: false, error: String(e.message).slice(0, 500) }); } }
const admin = await new Client().login('admin');
const must = async (route, method = 'GET', body) => { const r = await admin.api(route, method, body); assert.equal(r.status, 200, `${method} ${route} -> ${r.status} ${JSON.stringify(r.data).slice(0, 300)}`); return r.data; };
const fails = async (route, method, body, status) => { const r = await admin.api(route, method, body); assert.equal(r.status, status, `${method} ${route} -> ${r.status} ${JSON.stringify(r.data).slice(0, 200)}`); return r.data; };

let zone;
await t('entrega: criar zona com regiões e 3 formas', async () => {
  const r = await must('/r/entrega-zonas', 'POST', { values: { name: 'Sudeste teste', order: 1, states: ['BR:SP', 'BR:RJ'], countries: [], postcodes: ['01000-000...05999-999'], methods: [
    { instance: '', type: 'flat_rate', title: 'Padrão', enabled: true, cost: '19,90', tax_status: 'none' },
    { instance: '', type: 'free_shipping', title: 'Grátis acima de 300', enabled: true, requires: 'min_amount', min_amount: '300' },
    { instance: '', type: 'local_pickup', title: 'Retirar', enabled: false, cost: '0', tax_status: 'none' }] } });
  zone = r.id; assert.match(zone, /^z\d+$/);
  const g = await must(`/r/entrega-zonas/${zone}`);
  assert.equal(g.values.methods.length, 3); assert.deepEqual(g.values.states.sort(), ['BR:RJ', 'BR:SP']);
  assert.equal(g.values.methods[1].min_amount, '300'); assert.equal(g.values.methods[2].enabled, false);
});
await t('entrega: editar remove forma e preserva ids', async () => {
  const g = await must(`/r/entrega-zonas/${zone}`);
  const keep = g.values.methods.slice(0, 2); keep[0].cost = '25';
  await must(`/r/entrega-zonas/${zone}`, 'PUT', { values: { methods: keep }, revision: g.revision });
  const h = await must(`/r/entrega-zonas/${zone}`);
  assert.equal(h.values.methods.length, 2); assert.equal(h.values.methods[0].cost, '25'); assert.equal(h.values.methods[0].instance, keep[0].instance);
});
await t('entrega: validações recusam frete grátis sem mínimo e custo inválido', async () => {
  const g = await must(`/r/entrega-zonas/${zone}`);
  await fails(`/r/entrega-zonas/${zone}`, 'PUT', { values: { methods: [{ instance: '', type: 'free_shipping', title: 'x', enabled: true, requires: 'min_amount', min_amount: '0' }] }, revision: g.revision }, 422);
  await fails(`/r/entrega-zonas/${zone}`, 'PUT', { values: { methods: [{ instance: '', type: 'flat_rate', title: 'x', enabled: true, cost: 'abc;drop' }] }, revision: g.revision }, 422);
});
await t('entrega: zona padrão não removível; zona real removível', async () => {
  await fails('/r/entrega-zonas/z0?confirm=1', 'DELETE', undefined, 409);
  await must(`/r/entrega-zonas/${zone}?confirm=1`, 'DELETE');
  await fails(`/r/entrega-zonas/${zone}`, 'GET', undefined, 404);
});
await t('entrega: classes CRUD + opções + diagnóstico', async () => {
  const c = await must('/r/entrega-classes', 'POST', { values: { name: 'Volumoso', slug: '', description: 'x' } });
  const g = await must(`/r/entrega-classes/${c.id}`); assert.equal(g.values.slug, 'volumoso');
  await must(`/r/entrega-classes/${c.id}?confirm=1`, 'DELETE');
  const cur = await must('/settings/entrega-opcoes'); await must('/settings/entrega-opcoes', 'PUT', { values: cur.values, revision: cur.revision });
  const d = await must('/view/entrega-diagnostico'); assert.ok(d.blocks.length >= 3);
  assert.ok(!JSON.stringify(d).match(/token/i) || /Credencial: (Configurada|Não configurada|Plugin inativo)/.test(JSON.stringify(d)));
});
await t('pagamentos: lista, leitura sem segredos, ativar/desativar, ordem', async () => {
  const l = await must('/r/pagamentos'); assert.ok(l.items.length >= 1);
  const id = l.items[0].id; const g = await must(`/r/pagamentos/${id}`);
  for (const f of g.fields.filter((f) => f.type === 'password')) assert.equal(g.values[f.key], '');
  await must(`/r/pagamentos/${id}/actions/desativar`, 'POST', { values: {}, confirm: true });
  assert.equal((await must('/r/pagamentos')).items.find((i) => i.id === id).enabled, 'Desativada');
  await must(`/r/pagamentos/${id}/actions/ativar`, 'POST', { values: {}, confirm: true });
  const h = await must(`/r/pagamentos/${id}`); await must(`/r/pagamentos/${id}`, 'PUT', { values: { pay_order: 7 }, revision: h.revision });
  assert.equal((await must(`/r/pagamentos/${id}`)).values.pay_order, 7);
  await fails('/r/pagamentos', 'POST', { values: {} }, 403); await fails('/r/pagamentos/cod?confirm=1', 'DELETE', undefined, 403);
  const s = await must('/view/pagamentos-saude'); assert.ok(s.blocks.length >= 2);
});
await t('emails: lista, edição, restaurar, teste, preview', async () => {
  const l = await must('/r/emails-loja'); assert.ok(l.items.length >= 5);
  const id = 'customer_processing_order'; const g = await must(`/r/emails-loja/${id}`);
  assert.ok(g.panels.some((p) => p.type === 'preview' && p.html.includes('<')));
  await must(`/r/emails-loja/${id}`, 'PUT', { values: { subject: 'Pedido {order_number} recebido', heading: 'Obrigado!' }, revision: g.revision });
  assert.equal((await must(`/r/emails-loja/${id}`)).values.subject, 'Pedido {order_number} recebido');
  const bad = await admin.api(`/r/emails-loja/new_order`, 'PUT', { values: { recipient: 'nao-e-email' }, revision: (await must('/r/emails-loja/new_order')).revision }); assert.equal(bad.status, 422);
  await must(`/r/emails-loja/${id}/actions/testar`, 'POST', { values: { to: 'teste@example.com' }, confirm: true });
  await must(`/r/emails-loja/${id}/actions/restaurar`, 'POST', { values: {}, confirm: true });
  assert.equal((await must(`/r/emails-loja/${id}`)).values.subject, '');
  await must(`/r/emails-loja/${id}/actions/desativar`, 'POST', { values: {}, confirm: true }); await must(`/r/emails-loja/${id}/actions/ativar`, 'POST', { values: {}, confirm: true });
});
await t('emails: identidade valida cores e grava Reply-To', async () => {
  const cur = await must('/settings/emails-identidade');
  await fails('/settings/emails-identidade', 'PUT', { values: { base_color: 'vermelho' }, revision: cur.revision }, 422);
  await must('/settings/emails-identidade', 'PUT', { values: { reply_to: 'suporte@example.com', base_color: '#112233' }, revision: cur.revision });
  assert.equal((await must('/settings/emails-identidade')).values.reply_to, 'suporte@example.com');
  assert.ok((await must('/view/emails-diagnostico')).blocks.length >= 3);
});
await t('analytics: três novas telas respondem, sem inventar dados', async () => {
  for (const v of ['vendas-situacao', 'vendas-estoque', 'vendas-engajamento']) {
    for (const q of ['', '?periodo=ano&base=todos', '?periodo=custom&de=2020-01-01&ate=2020-01-31&comparar=nao']) {
      const r = await must(`/view/${v}${q}`); assert.ok(r.blocks.length >= 3, v);
    }
  }
  const e = JSON.stringify(await must('/view/vendas-estoque')); assert.ok(e.includes('Indisponível'));
  const f = JSON.stringify(await must('/view/vendas-engajamento')); assert.ok(f.includes('Funil de conversão') && f.includes('Indisponível'));
});
await t('catálogo: marcas e atributos com valores', async () => {
  const b = await must('/r/marcas', 'POST', { values: { name: 'Marca Teste' } }); await must(`/r/marcas/${b.id}?confirm=1`, 'DELETE');
  const a = await must('/r/atributos', 'POST', { values: { name: 'Tamanho Teste', slug: 'tamteste', orderby: 'menu_order', archives: false, terms: ['P', 'M', 'G'] } });
  let g = await must(`/r/atributos/${a.id}`); assert.deepEqual(g.values.terms.sort(), ['G', 'M', 'P']);
  await must(`/r/atributos/${a.id}`, 'PUT', { values: { name: 'Tamanho Teste', terms: ['P', 'GG'] }, revision: g.revision });
  g = await must(`/r/atributos/${a.id}`); assert.deepEqual(g.values.terms.sort(), ['GG', 'P']); assert.equal(g.values.slug, 'tamteste');
  await must(`/r/atributos/${a.id}?confirm=1`, 'DELETE'); await fails(`/r/atributos/${a.id}`, 'GET', undefined, 404);
});
await t('impostos: classe, alíquota (validação), opções', async () => {
  const c = await must('/r/impostos-classes', 'POST', { values: { name: 'Reduzida' } });
  const r = await must('/r/impostos-aliquotas', 'POST', { values: { name: 'ICMS', rate: '18', country: 'BR', state: 'SP', postcodes: ['01000-000...05999-999'], cities: [], class: c.id, priority: 1, compound: false, shipping: true } });
  const g = await must(`/r/impostos-aliquotas/${r.id}`); assert.equal(g.values.rate, '18'); assert.equal(g.values.postcodes.length, 1);
  await fails('/r/impostos-aliquotas', 'POST', { values: { name: 'x', rate: '150', country: 'BR', state: '', postcodes: [], cities: [], class: '', priority: 1, compound: false, shipping: false } }, 422);
  await must(`/r/impostos-aliquotas/${r.id}?confirm=1`, 'DELETE'); await must(`/r/impostos-classes/${c.id}?confirm=1`, 'DELETE');
  await fails('/r/impostos-classes/padrao?confirm=1', 'DELETE', undefined, 409);
  const cur = await must('/settings/impostos-opcoes'); await must('/settings/impostos-opcoes', 'PUT', { values: cur.values, revision: cur.revision });
});
await t('config: checkout, contas, produtos, páginas gravam', async () => {
  for (const id of ['config-checkout', 'config-contas', 'config-produtos', 'config-paginas']) { const cur = await must(`/settings/${id}`); await must(`/settings/${id}`, 'PUT', { values: cur.values, revision: cur.revision }); }
});
await t('sistema: reembolsos, ações agendadas, logs, integrações', async () => {
  for (const v of ['reembolsos', 'acoes-agendadas', 'logs-woocommerce', 'integracoes']) assert.ok((await must(`/view/${v}`)).blocks.length >= 1, v);
  const o = (await must('/r/pedidos?status=wc-processing')).items[0] ?? (await must('/r/pedidos')).items[0];
  await fails('/view/reembolsos/actions/registrar', 'POST', { values: { order: Number(o.id), amount: '99999999', reason: 'x', restock: false }, confirm: true }, 422);
  await fails('/view/reembolsos/actions/registrar', 'POST', { values: { order: 999999, amount: '1', reason: '', restock: false }, confirm: true }, 404);
  await fails('/view/integracoes/actions/revogar', 'POST', { values: { id: 999999 }, confirm: true }, 404);
  const logs = JSON.stringify(await must('/view/logs-woocommerce')); assert.ok(!/AKIA|secret=[A-Za-z0-9]{6}/.test(logs));
});
await t('configurações do site: escrita, mídia, privacidade, moeda, visibilidade', async () => {
  for (const id of ['config-escrita', 'config-midia', 'config-privacidade', 'config-moeda', 'config-visibilidade']) { const cur = await must(`/settings/${id}`); await must(`/settings/${id}`, 'PUT', { values: cur.values, revision: cur.revision }); }
  const m = await must('/settings/config-midia'); assert.equal(typeof m.values.folders, 'boolean');
});
await t('perfil: exige senha atual, valida tamanho, mantém sessão', async () => {
  const cur = await must('/settings/meu-perfil'); const v = { ...cur.values };
  await fails('/settings/meu-perfil', 'PUT', { values: { ...v, email: 'outro@example.com', current_password: 'errada' }, revision: cur.revision }, 403);
  await fails('/settings/meu-perfil', 'PUT', { values: { ...v, new_password: 'curta', current_password: process.env.LAB_PASS }, revision: cur.revision }, 422);
  await must('/settings/meu-perfil', 'PUT', { values: { ...v, display_name: 'Admin Lab' }, revision: cur.revision });
  assert.equal((await must('/settings/meu-perfil')).values.display_name, 'Admin Lab');
});
await t('permissão: assinante nega os módulos novos', async () => {
  const sub = await new Client().login('assinante');
  for (const r of ['/r/entrega-zonas', '/r/pagamentos', '/r/emails-loja', '/view/entrega-diagnostico']) assert.ok([401, 403, 404].includes((await sub.api(r)).status), r);
});
fs.writeFileSync(new URL('./native.json', import.meta.url), JSON.stringify(out, null, 1));
for (const r of out) console.log(r.ok ? 'OK  ' : 'FAIL', r.name, r.error ?? '');
process.exit(out.every((r) => r.ok) ? 0 : 1);
