/* Evidência funcional por capacidade, contra o laboratório. Cada teste declara os IDs que cobre. */
import fs from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client, RESULTS, URL_ } from './client.mjs';
// Causa raiz da "contaminação": os casos criam cadastros de nome fixo (produto, cupom, categoria, cliente) e partem do laboratório recém-semeado.
// Em vez de uma cascata de falhas enganosas numa segunda execução, a suíte marca o laboratório como usado e recusa rodar de novo sem recriá-lo.
{ const wpEval = (c) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME || 'mm-ap2') + '-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + c], { encoding: 'utf8' });
  if (wpEval('echo get_option("ap2_api_suite_used") ? "usado" : "novo"; update_option("ap2_api_suite_used", time(), false);') === 'usado') { console.error('Laboratório já usado por esta suíte: recrie com lab.sh down && lab.sh up (os casos criam cadastros de nome fixo).'); process.exit(3); } }

const results = [];
async function t(ids, name, fn) {
  try { await fn(); results.push({ ids: ids.split(' '), name, ok: true }); }
  catch (e) { results.push({ ids: ids.split(' '), name, ok: false, error: String(e.message).slice(0, 600) }); }
}
const admin = await new Client().login('admin');
const must = async (c, route, method = 'GET', body) => { const r = await c.api(route, method, body); assert.equal(r.status, 200, `${method} ${route} -> ${r.status} ${JSON.stringify(r.data).slice(0, 300)}`); return r.data; };
const get = (route) => must(admin, route);
const RUN = Date.now().toString(36); // fixtures únicas por execução: reexecutar no mesmo laboratório não colide com sobras da anterior
const create = async (screen, values) => (await must(admin, `/r/${screen}`, 'POST', { values })).id;
const save = async (screen, id, values) => { const cur = await get(`/r/${screen}/${id}`); return must(admin, `/r/${screen}/${id}`, 'PUT', { values, revision: cur.revision }); };
const act = (screen, id, action, values = {}) => must(admin, `/r/${screen}/${id}/actions/${action}`, 'POST', { values, confirm: true });
const del = (screen, id) => must(admin, `/r/${screen}/${id}?confirm=1`, 'DELETE');
const settings = async (screen, values) => { const cur = await get(`/settings/${screen}`); return must(admin, `/settings/${screen}`, 'PUT', { values, revision: cur.revision }); };
const view = (id) => get(`/view/${id}`);
const first = async (screen, q = '') => (await get(`/r/${screen}${q}`)).items[0];

await t('S01', 'anônimo negado', async () => {
  const anon = new Client();
  for (const route of ['/schema', '/r/produtos', '/r/pedidos/1', '/settings/config-geral', '/view/inicio', '/lookup/products']) assert.equal((await anon.api(route)).status, 401, route);
  assert.equal((await anon.api('/r/produtos', 'POST', { values: { name: 'x' } })).status, 401);
});
await t('S02', 'capacidade insuficiente', async () => {
  const sub = await new Client().login('assinante');
  assert.equal(sub.boot, null);
  const editor = await new Client().login('editora');
  for (const route of ['/r/produtos', '/r/pedidos', '/r/plugins', '/settings/config-geral', '/view/registros', '/r/usuarios']) assert.equal((await editor.api(route)).status, 403, route);
  const screens = (await must(editor, '/schema')).screens.map((s) => s.id);
  assert(screens.includes('posts') && !screens.includes('pedidos') && !screens.includes('plugins'));
  const manager = await new Client().login('gerente');
  assert.equal((await manager.api('/r/usuarios/1', 'PUT', { values: { role: 'subscriber' }, revision: 'x' })).status, 403);
});
await t('S03', 'sem nonce não há sessão', async () => {
  const r = await admin.api('/r/cupons', 'POST', { values: { code: 'CSRF', amount: '1' } }, { 'X-WP-Nonce': '' });
  assert([401, 403].includes(r.status), String(r.status));
  assert([401, 403].includes((await admin.api('/schema', 'GET', undefined, { 'X-WP-Nonce': 'forjado' })).status));
});
await t('S04', 'validação no servidor', async () => {
  let r = await admin.api('/r/cupons', 'POST', { values: { code: '', amount: 'abc', inexistente: 1 } });
  assert.equal(r.status, 422); assert(r.data.data.fields.code && r.data.data.fields.amount && r.data.data.fields.inexistente);
  r = await admin.api('/r/produtos', 'POST', { values: { name: 'x', status: 'invalido' } }); assert.equal(r.status, 422);
});
await t('S06', 'sem cache', async () => {
  const r = await admin.api('/schema'); assert.match(r.headers.get('cache-control'), /no-store/);
  assert.match((await admin.raw('/dashboard/')).headers.get('cache-control'), /no-(store|cache)/);
});
await t('F01', 'documento próprio', async () => {
  const html = await (await admin.raw('/dashboard/produtos')).text();
  assert.match(html, /archpanel-boot/);
  assert(!/wp-admin\/css|wp-includes|themes\/|admin-bar/.test(html), 'asset externo no documento');
  assert.equal((html.match(/<script/g) || []).length, 2);
});

/* Catálogo */
let product, variable, cat, tag, media;
await t('G02', 'upload validado', async () => {
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWpe5wAAAABJRU5ErkJggg==', 'base64');
  const ok = new FormData(); ok.append('file', new Blob([png], { type: 'image/png' }), 'ponto.png');
  media = (await must(admin, '/upload', 'POST', ok)).id;
  const bad = new FormData(); bad.append('file', new Blob(['<?php echo 1;']), 'x.php');
  assert.equal((await admin.api('/upload', 'POST', bad)).status, 415);
  const fake = new FormData(); fake.append('file', new Blob(['<?php echo 1;'], { type: 'image/png' }), 'x.png');
  assert.equal((await admin.api('/upload', 'POST', fake)).status, 415);
});
await t('G01', 'listar mídia', async () => { assert((await get('/r/midia?search=camisa')).total >= 1); });
await t('G03', 'editar mídia', async () => { const r = await save('midia', media, { alt: 'Texto alternativo', title: 'Ponto' }); assert.equal(r.values.alt, 'Texto alternativo'); });
await t('P06', 'categorias', async () => { cat = await create('categorias-de-produto', { name: 'Calças API' }); await save('categorias-de-produto', cat, { description: 'd' }); assert.equal((await get(`/r/categorias-de-produto/${cat}`)).values.description, 'd'); const x = await create('categorias-de-produto', { name: 'Temp API' }); await del('categorias-de-produto', x); });
await t('P07', 'tags', async () => { tag = await create('tags-de-produto', { name: 'Promo API' }); await save('tags-de-produto', tag, { name: 'Promo API 2' }); assert.equal((await get(`/r/tags-de-produto/${tag}`)).values.name, 'Promo API 2'); });
await t('P02', 'criar simples', async () => { product = await create('produtos', { name: 'Camisa API', regular_price: '99,90', categories: [cat], tags: [tag] }); const r = await get(`/r/produtos/${product}`); assert.equal(r.values.regular_price, '99.90'); assert.equal(r.values.status, 'draft'); });
await t('P01', 'listar/buscar/filtrar', async () => { assert.equal((await get('/r/produtos?search=Camisa+API')).total, 1); const all = await get('/r/produtos?per_page=10&page=2'); assert.equal(all.items.length, 10); assert((await get('/r/produtos?status=draft')).items.every((i) => i.status === 'Rascunho')); });
await t('P03 S04', 'editar preços e revisão', async () => {
  const cur = await get(`/r/produtos/${product}`);
  await save('produtos', product, { sale_price: '79', description: '<p>ok</p>' });
  const stale = await admin.api(`/r/produtos/${product}`, 'PUT', { values: { name: 'x' }, revision: cur.revision }); assert.equal(stale.status, 409);
  const bad = await admin.api(`/r/produtos/${product}`, 'PUT', { values: { sale_price: '500' }, revision: (await get(`/r/produtos/${product}`)).revision }); assert.equal(bad.status, 422);
});
await t('P08', 'imagem e galeria', async () => { const r = await save('produtos', product, { image: media, gallery: [media] }); assert.equal(r.values.image, media); assert.deepEqual(r.values.gallery, [media]); });
await t('P09', 'peso e dimensões', async () => { const r = await save('produtos', product, { weight: '0.4', length: '30', width: '20', height: '5' }); assert.equal(r.values.length, '30'); });
await t('P10', 'estoque', async () => { await act('produtos', product, 'estoque', { quantity: '12' }); assert.equal((await get(`/r/produtos/${product}`)).values.stock_quantity, '12'); });
await t('P11', 'relacionados', async () => { const other = Number((await first('produtos', '?search=Produto+de+teste+2')).id); const r = await save('produtos', product, { upsell_ids: [other], cross_sell_ids: [other] }); assert.deepEqual(r.values.upsell_ids, [other]); });
await t('P04', 'atributos', async () => {
  variable = await create('produtos', { name: 'Polo variável API', type: 'variable', attributes: [{ name: 'Tamanho', options: ['M', 'G'], visible: true, variation: true }] });
  assert.equal((await get(`/r/produtos/${variable}`)).values.attributes[0].options.length, 2);
});
await t('P05', 'variações', async () => {
  await act('produtos', variable, 'gerar-variacoes');
  let r = await get(`/r/produtos/${variable}`); assert.equal(r.values.variations.length, 2);
  r = await save('produtos', variable, { variations: r.values.variations.map((v, i) => ({ ...v, sku: 'POLO-API-' + i, regular_price: '50', stock_quantity: '3', enabled: true })) });
  assert.equal(r.values.variations[0].stock_quantity, '3'); assert.equal(r.values.variations[1].regular_price, '50');
});
await t('P15', 'aprovar e reverter', async () => {
  await act('produtos', product, 'publicar'); assert.equal((await get(`/r/produtos/${product}`)).values.status, 'publish');
  await save('produtos', product, { name: 'Nome errado' }); await act('produtos', product, 'reverter');
  assert.equal((await get(`/r/produtos/${product}`)).values.name, 'Camisa API');
});
await t('P12', 'em massa', async () => { const r = await must(admin, '/r/produtos/bulk', 'POST', { action: 'rascunho', ids: [product], confirm: true }); assert.equal(r.done, 1); assert.equal((await get(`/r/produtos/${product}`)).values.status, 'draft'); });
await t('P13', 'lixeira/restaurar/excluir', async () => {
  const x = await create('produtos', { name: 'Descartável API' });
  await act('produtos', x, 'lixeira'); assert.equal((await get(`/r/produtos/${x}`)).values.status, 'trash');
  await act('produtos', x, 'restaurar'); assert.notEqual((await get(`/r/produtos/${x}`)).values.status, 'trash');
  await act('produtos', x, 'lixeira'); assert.equal((await admin.api(`/r/produtos/${x}`, 'DELETE')).status, 428); await del('produtos', x);
  assert.equal((await admin.api(`/r/produtos/${x}`)).status, 404);
});
await t('P14', 'qualidade', async () => { const v = await view('qualidade-do-catalogo'); assert(v.blocks[1].rows.length > 0); });
await t('G04', 'excluir mídia', async () => { const png = new FormData(); png.append('file', new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWpe5wAAAABJRU5ErkJggg==', 'base64')], { type: 'image/png' }), 'apagar.png'); const id = (await must(admin, '/upload', 'POST', png)).id; await del('midia', id); assert.equal((await admin.api(`/r/midia/${id}`)).status, 404); });

/* Vendas */
let order;
await t('O06', 'pedido manual', async () => { order = await create('pedidos', { items: [{ product_id: Number((await first('produtos', '?search=Produto+de+teste+3')).id), quantity: '2' }], billing_first_name: 'Manual', billing_email: 'manual@example.invalid' }); assert.equal((await get(`/r/pedidos/${order}`)).values._status, 'pending'); });
await t('O01', 'listar/filtrar', async () => { assert((await get('/r/pedidos')).total >= 7); assert((await get('/r/pedidos?status=processing')).items.every((i) => /Process/i.test(i.status))); assert((await get('/r/pedidos?search=Comprador1')).total >= 1); assert((await get('/r/pedidos?period=1')).total >= 1); });
await t('O02', 'detalhe', async () => { const r = await get(`/r/pedidos/${order}`); assert.equal(r.panels.find((x) => x.type === 'lines').items.length, 1); assert.equal(r.values.billing_email, 'manual@example.invalid'); });
await t('O06', 'pedido manual com variação e estoque', async () => {
  const items = (await get('/lookup/sellable?search=Polo+vari%C3%A1vel+API')).items; assert(items.length >= 2, JSON.stringify(items));
  const id = await create('pedidos', { items: [{ product_id: items[0].id, quantity: '1' }], billing_first_name: 'Variação' });
  assert.equal((await get(`/r/pedidos/${id}`)).panels.find((x) => x.type === 'lines').items.length, 1);
  assert.equal((await admin.api('/r/pedidos', 'POST', { values: { items: [{ product_id: Number(variable), quantity: '1' }] } })).status, 422);
  assert.equal((await admin.api('/r/pedidos', 'POST', { values: { items: [{ product_id: items[0].id, quantity: '999' }] } })).status, 422);
});
await t('O03', 'notas', async () => { await act('pedidos', order, 'nota', { note: 'Cliente ligou' }); assert((await get(`/r/pedidos/${order}`)).panels.find((x) => x.type === 'table' && /observa/i.test(x.title)).rows.some((x) => x.cells.includes('Cliente ligou'))); });
await t('O04', 'status', async () => { await act('pedidos', order, 'situacao', { status: 'processing' }); assert.equal((await get(`/r/pedidos/${order}`)).values._status, 'processing'); assert.equal((await admin.api(`/r/pedidos/${order}/actions/situacao`, 'POST', { values: { status: 'pending' }, confirm: true })).status, 422); assert.equal((await admin.api(`/r/pedidos/${order}/actions/situacao`, 'POST', { values: { status: 'completed' } })).status, 428); });
await t('O05', 'corrigir entrega', async () => { const r = await save('pedidos', order, { shipping_city: 'Registro', billing_phone: '13999990000' }); assert.equal(r.values.shipping_city, 'Registro'); });
await t('C01', 'contas e assinantes', async () => { assert((await get('/r/clientes?kind=buyer')).items.every((i) => i.kind === 'Comprador')); assert((await get('/r/clientes?kind=none')).items.every((i) => i.kind === 'Sem compras')); assert((await get('/r/clientes')).total >= 2); });
await t('C02', 'compradores e histórico', async () => { const b = await get('/r/clientes?kind=buyer'); assert.equal(b.total, 1); assert((await get(`/r/clientes/${b.items[0].id}`)).panels.find((x) => x.type === 'table').rows.length >= 3); });
let client;
await t('C04', 'criar cliente', async () => { client = await create('clientes', { email: 'novo.api@example.invalid', first_name: 'Novo' }); assert.equal((await get(`/r/clientes/${client}`)).values.first_name, 'Novo'); });
await t('C03', 'editar contato', async () => { assert.equal((await save('clientes', client, { billing_phone: '1399', billing_city: 'Registro' })).values.billing_city, 'Registro'); });
await t('U01', 'usuário da equipe', async () => { const id = await create('usuarios', { login: 'equipe_api', email: 'equipe.api@example.invalid', role: 'editor' }); assert.equal((await get(`/r/usuarios/${id}`)).values.role, 'editor'); });
await t('U02', 'papel sem escalada', async () => {
  const id = (await first('usuarios', '?search=equipe_api')).id;
  await save('usuarios', id, { role: 'author' });
  const manager = await new Client().login('gerente');
  assert.equal((await manager.api('/r/usuarios', 'POST', { values: { login: 'x', email: 'x@example.invalid', role: 'administrator' } })).status, 403);
  const self = await get('/r/usuarios/1'); assert.equal((await admin.api('/r/usuarios/1', 'PUT', { values: { role: 'editor' }, revision: self.revision })).status, 403);
});
await t('U03', 'excluir usuário', async () => { const id = (await first('usuarios', '?search=equipe_api')).id; await del('usuarios', id); assert.equal((await admin.api('/r/usuarios/1?confirm=1', 'DELETE')).status, 403); });
let coupon;
await t('K01', 'cupom criar/editar', async () => { coupon = await create('cupons', { code: 'API10', amount: '10', status: 'publish' }); assert.equal((await save('cupons', coupon, { amount: '15' })).values.amount, '15'); assert.equal((await admin.api('/r/cupons', 'POST', { values: { code: 'api10', amount: '1' } })).status, 422); });
await t('K02', 'restrições', async () => { const r = await save('cupons', coupon, { minimum_amount: '50', usage_limit: '5', usage_limit_per_user: '1', date_expires: '2027-12-31', individual_use: true, email_restrictions: ['a@example.invalid'] }); assert.equal(r.values.usage_limit, '5'); assert.equal(r.values.date_expires, '2027-12-31'); });
await t('K03', 'uso', async () => { assert.equal((await get(`/r/cupons/${coupon}`)).panels[0].items[0].label, 'Usos registrados'); });

/* Conteúdo */
for (const [cap, screen] of [['T01', 'paginas'], ['T02', 'posts']]) await t(cap, screen, async () => {
  const id = await create(screen, { title: 'Conteúdo API ' + screen, content: '<p>oi</p>' });
  assert.equal((await save(screen, id, { status: 'publish', excerpt: 'r' })).values.status, 'publish');
  await del(screen, id); assert.equal((await get(`/r/${screen}/${id}`)).values.status, 'trash'); await act(screen, id, 'restaurar'); await del(screen, id); await del(screen, id);
});
await t('T03', 'taxonomias de posts', async () => { const c = await create('categorias-de-posts', { name: 'Dicas API' }); const g = await create('tags-de-posts', { name: 'tag api' }); const p = await create('posts', { title: 'Com termos', categories: [c], tags: [g] }); assert.deepEqual((await get(`/r/posts/${p}`)).values.categories, [c]); });
await t('T04', 'comentários', async () => { const c = await first('comentarios', '?status=hold'); await act('comentarios', c.id, 'aprovar'); await act('comentarios', c.id, 'responder', { reply: 'Obrigado' }); await save('comentarios', c.id, { content: 'editado' }); assert.equal((await get(`/r/comentarios/${c.id}`)).values.content, 'editado'); });
await t('T05', 'menus: hierarquia estável, âncora/telefone e validação antes de gravar', async () => {
  const m = await first('menus'); let r = await save('menus', m.id, { items: [{ title: 'A', url: '#' }, { title: 'B', url: 'tel:+551399990000', depth: '1' }, { title: 'C', url: '/c' }], locations: ['principal'] });
  assert.deepEqual(r.values.items.map((i) => [i.title, i.depth]), [['A', '0'], ['B', '1'], ['C', '0']]);
  const [a, b, c] = r.values.items;
  r = await save('menus', m.id, { items: [c, a, b] }); assert.deepEqual(r.values.items.map((i) => [i.title, i.depth]), [['C', '0'], ['A', '0'], ['B', '1']]);
  const bad = await admin.api(`/r/menus/${m.id}`, 'PUT', { values: { name: 'Não grava', items: [{ title: 'X', url: 'javascript:alert(1)' }] }, revision: r.revision });
  assert.equal(bad.status, 422); assert.notEqual((await get(`/r/menus/${m.id}`)).values.name, 'Não grava');
  const n = await create('menus', { name: 'Rodapé API' }); await del('menus', n);
});
await t('T06', 'editor externo', async () => { const p = await first('paginas'); assert((await get(`/r/paginas/${p.id}`)).links.some((l) => l.legacy?.startsWith('post.php'))); });

/* Marketing */
let contact, template, campaign;
await t('M01', 'contatos', async () => { assert((await get('/r/contatos')).total >= 5); contact = await create('contatos', { email: 'api.contato@example.invalid', first_name: 'Api' }); const r = await save('contatos', contact, { last_name: 'Teste' }); assert.equal(r.values.last_name, 'Teste'); assert.equal(r.panels[0].items[1].value, 'Não'); });
await t('M02', 'consentimento e supressão', async () => { const c = await first('contatos', '?search=contato1'); await act('contatos', c.id, 'revogar', { evidence: 'Pediu por telefone' }); await act('contatos', c.id, 'bloquear'); const r = await get(`/r/contatos/${c.id}`); assert.equal(r.panels[0].items[1].value, 'Não'); assert(!r.actions.some((a) => /conceder/i.test(a.id))); });
await t('M03', 'segmentos com grupos', async () => {
  const rules = { match: 'all', rules: [{ field: 'consent', op: 'is', value: 'granted' }, { match: 'any', rules: [{ field: 'tag', op: 'has', value: 'vip' }, { field: 'orders', op: 'gte', value: '2' }] }] };
  const id = await create('segmentos', { name: 'Todos API', rules });
  await save('segmentos', id, { name: 'Todos API 2' });
  const r = await get(`/r/segmentos/${id}`); assert.equal(r.values.name, 'Todos API 2'); assert.equal(r.values.rules.rules[1].rules.length, 2);
  assert.equal((await admin.api('/r/segmentos', 'POST', { values: { name: 'Vazio', rules: { match: 'all', rules: [] } } })).status, 422);
  await del('segmentos', id);
});
await t('M04', 'modelos: propriedades por bloco e colunas', async () => {
  template = await create('modelos', { name: 'Modelo API' });
  let r = await save('modelos', template, { subject: 'Assunto', color_accent: '#224466', blocks: [{ type: 'heading', heading__value: 'Olá', heading__level: '2' }, { type: 'text', text__value: 'Corpo', box__pad_y: '20' }, { type: 'button', button__value: 'Ver', button__url: '{{link_loja}}' }, { type: 'columns', columns__count: '2', cols0: [{ type: 'text', text__value: 'Esquerda' }], cols1: [{ type: 'spacer', spacer__height: '30' }] }] });
  assert.equal(r.values.blocks.length, 4); assert.equal(r.values.blocks[0].heading__level, '2'); assert.equal(r.values.blocks[1].box__pad_y, '20');
  assert.equal(r.values.blocks[3].cols0[0].text__value, 'Esquerda'); assert.equal(r.values.blocks[3].cols1[0].spacer__height, '30'); assert.equal(r.values.color_accent, '#224466');
  r = await save('modelos', template, { blocks: r.values.blocks.slice(0, 3) }); assert.equal(r.values.blocks[2].button__url, '{{link_loja}}');
});
await t('M05', 'campanhas', async () => { campaign = await create('campanhas', { name: 'Campanha API', template_id: template, audience: 'all|', subject: 'Teste' }); assert.equal((await save('campanhas', campaign, { preheader: 'prévia' })).values.preheader, 'prévia'); });
await t('M07', 'teste de envio (laboratório)', async () => { await act('campanhas', campaign, 'testar', { email: 'teste@example.invalid' }); assert.equal((await admin.api(`/r/campanhas/${campaign}/actions/testar`, 'POST', { values: { email: 'fora@example.invalid' } })).status, 422); });
await t('M06', 'aprovar/pausar/cancelar', async () => {
  let r = await get(`/r/campanhas/${campaign}`); const n = r.values._recipients; assert.equal(r.panels[0].items[1].value, String(n)); assert.equal(n, 1, 'modo teste: somente o endereço de teste');
  assert.equal((await admin.api(`/r/campanhas/${campaign}/actions/aprovar`, 'POST', { values: { confirmed: String(n + 5) }, confirm: true })).status, 422);
  await save('campanhas', campaign, { scheduled: '2027-12-01T10:00' });
  await act('campanhas', campaign, 'aprovar', { confirmed: String(n) });
  assert.equal((await get(`/r/campanhas/${campaign}`)).values._status, 'approved');
  await act('campanhas', campaign, 'pausar'); await act('campanhas', campaign, 'cancelar'); assert.equal((await get(`/r/campanhas/${campaign}`)).values._status, 'cancelled');
});
await t('M08', 'automações: estado', async () => { const made = await create('automacoes', { recipe: 'carrinho' }); assert(made); const list = await get('/r/automacoes'); assert(list.total >= 1); const r = await get(`/r/automacoes/${made}`); assert.equal(r.panels.length, 4); assert.equal(r.values._status, 'inactive'); await act('automacoes', made, 'publicar'); });
await t('M09', 'editor de automação: desenho, publicação, versões e concorrência', async () => {
  const id = await create('automacoes', { recipe: 'blank' });
  let r = await get(`/r/automacoes/${id}`);
  const flow = { nodes: [{ ...r.values.flow.nodes[0], next: 'n3' }, { id: 'n3', type: 'delay', x: 320, y: 24, props: { amount: 2, unit: 'd' }, next: 'n4' }, { id: 'n4', type: 'tag', x: 620, y: 24, props: { action: 'add', name: 'api' }, next: 'n2' }, { ...r.values.flow.nodes[1], x: 920 }] };
  const stale = r.revision;
  r = await save('automacoes', id, { name: 'Fluxo API', flow }); assert.equal(r.values.flow.nodes.length, 4); assert.equal(r.panels[1].rows.length, 0, JSON.stringify(r.panels[1].rows));
  assert.equal((await admin.api(`/r/automacoes/${id}`, 'PUT', { values: { name: 'x' }, revision: stale })).status, 409);
  assert.equal((await admin.api(`/r/automacoes/${id}`, 'PUT', { values: { flow: 'texto' }, revision: r.revision })).status, 422);
  await act('automacoes', id, 'publicar');
  r = await save('automacoes', id, { flow: { nodes: [{ ...flow.nodes[0], next: '' }] } });
  assert((await admin.api(`/r/automacoes/${id}/actions/publicar`, 'POST', { values: {}, confirm: true })).status >= 400);
  const versions = r.actions.find((a) => a.id === 'restaurar-versao').fields[0].options;
  const published = versions.find((o) => o.label.includes('publicação'));
  await act('automacoes', id, 'restaurar-versao', { revision: published.value });
  assert.equal((await get(`/r/automacoes/${id}`)).values.flow.nodes.length, 4);
  await act('automacoes', id, 'ligar'); await act('automacoes', id, 'pausar'); await act('automacoes', id, 'retomar'); await act('automacoes', id, 'desligar');
  assert.equal((await (await new Client().login('editora')).api(`/r/automacoes/${id}`)).status, 403);
  await del('automacoes', id);
});
await t('M10', 'bloqueios', async () => { await must(admin, '/view/entregas/actions/bloquear', 'POST', { values: { email: 'bloqueado@example.invalid' }, confirm: true }); assert((await view('entregas')).blocks[2].rows.length >= 1); });
await t('M11', 'fila', async () => { assert((await view('entregas')).blocks[1].rows.some((r) => r.cells.includes('retorno fictício de laboratório'))); });
await t('M12 H03', 'desempenho', async () => { assert((await view('desempenho-marketing')).blocks[1].rows.length >= 1); assert((await view('relatorio-clientes')).blocks[0].items.length >= 4); });

/* Relacionamento */
await t('W01', 'favoritos', async () => { const l = await first('favoritos'); assert.equal((await get(`/r/favoritos/${l.id}`)).panels[1].rows.length, 1); });
await t('W02', 'avaliações', async () => { const r = await first('avaliacoes', '?status=hold'); await act('avaliacoes', r.id, 'aprovar'); await act('avaliacoes', r.id, 'responder', { reply: 'Agradecemos' }); assert.equal((await get(`/r/avaliacoes/${r.id}`)).panels[2].rows.length, 1); });
await t('W03', 'satisfação', async () => { const v = await view('satisfacao'); assert.equal(v.blocks[0].items[0].value, '1'); assert(v.blocks[1].rows[0].cells[2].includes('Resposta fictícia')); });
await t('W04', 'link de avaliação', async () => { const o = await first('pedidos', '?status=completed'); const r = await must(admin, '/view/satisfacao/actions/convite', 'POST', { values: { order: o.id, days: '10' } }); assert.match(r.secretLink, /#token=[a-f0-9]{64}/); });

/* Configurações e operação */
await t('E01', 'gerais', async () => { assert.equal((await settings('config-geral', { description: 'Frase API' })).values.description, 'Frase API'); });
await t('E02', 'leitura', async () => { assert.equal((await settings('config-leitura', { per_page: '7' })).values.per_page, '7'); });
await t('E03', 'discussão', async () => { assert.equal((await settings('config-discussao', { moderation: true })).values.moderation, true); });
await t('E04', 'links permanentes', async () => { await settings('config-links', { structure: '/%year%/%monthnum%/%postname%/' }); assert.equal((await settings('config-links', { structure: '/%postname%/' })).values.structure, '/%postname%/'); });
await t('E05', 'loja', async () => { assert.equal((await settings('config-loja', { city: 'Registro', coupons: true })).values.city, 'Registro'); });
await t('E06', 'estoque', async () => { assert.equal((await settings('config-estoque', { low: '3' })).values.low, '3'); });
await t('B01', 'unidades e horários', async () => { assert.equal((await settings('unidade-registro', { hours_mon: '09:00-12:00, 13:00-18:00', phone: '(13) 90000-0000' })).values.hours_mon, '09:00-12:00, 13:00-18:00'); const cur = await get('/settings/unidade-registro'); assert.equal((await admin.api('/settings/unidade-registro', 'PUT', { values: { hours_tue: '25:00-26:00' }, revision: cur.revision })).status, 422); });
await t('B02', 'feriados e fechamentos', async () => { const r = await settings('unidade-registro', { exceptions: '12-25 fechado Natal', closure_from: '2027-01-02', closure_to: '2027-01-05', closure_message: 'Balanço' }); assert.equal(r.values.closure_message, 'Balanço'); assert.match(r.values.exceptions, /12-25 fechado Natal/); });
await t('B03', 'whatsapp', async () => { assert.equal((await settings('unidade-registro', { service_hours_mon: '10:00-16:00' })).values.service_hours_mon, '10:00-16:00'); assert.equal((await settings('mensagens-whatsapp', { cta_open: 'Falar agora' })).values.cta_open, 'Falar agora'); });
await t('B04', 'identidade ArchGTi', async () => { assert.equal((await settings('suporte-archgti', { support_text: 'Suporte API' })).values.support_text, 'Suporte API'); });
await t('V01', 'consentimento', async () => { assert.equal((await settings('consentimento', { title: 'Cookies API' })).values.title, 'Cookies API'); });
await t('V02', 'solicitações LGPD', async () => { const id = await create('solicitacoes-de-dados', { email: `titular-${RUN}@example.invalid`, kind: 'export_personal_data' }); assert.equal((await get(`/r/solicitacoes-de-dados/${id}`)).values._status, 'request-pending'); await act('solicitacoes-de-dados', id, 'reenviar'); });

/* Sistema */
await t('Y01', 'plugins', async () => { const w = (await get('/r/plugins?search=Wishlist')).items[0] || (await get('/r/plugins?search=Favoritos')).items[0]; assert(w, 'plugin não encontrado'); await act('plugins', w.id, 'desativar'); assert.equal((await get(`/r/plugins/${w.id}`)).values._active, false); await act('plugins', w.id, 'ativar'); const me = (await get('/r/plugins?search=ArchPanel')).items[0]; assert.equal((await admin.api(`/r/plugins/${me.id}/actions/desativar`, 'POST', { confirm: true })).status, 409); });
await t('Y02', 'temas', async () => { const list = (await get('/r/temas')).items; const current = list.find((x) => x.status === 'Em uso'); const other = list.find((x) => x.status !== 'Em uso'); assert(other); await act('temas', other.id, 'ativar'); await act('temas', current.id, 'ativar'); assert.equal((await get(`/r/temas/${current.id}`)).values._current, true); });
await t('Y03', 'atualizações', async () => { await must(admin, '/view/atualizacoes/actions/verificar', 'POST', {}); assert.equal((await view('atualizacoes')).blocks[0].items[0].label, 'WordPress'); });
await t('Y05 X04', 'diagnóstico', async () => { const rows = (await view('diagnostico')).blocks[0].rows.map((r) => r.cells[0]); assert(rows.includes('Banco de dados') && rows.includes('Adaptador de exemplo')); });
await t('Y06 S05', 'registros e auditoria', async () => { const v = await view('registros?search=produtos'); assert(v.blocks[0].rows.some((r) => r.cells[2] === 'criar' && r.cells[3] === 'produtos')); assert(!JSON.stringify(v).includes('novo.api@example.invalid'), 'valor vazou para o registro'); });
await t('Y07', 'manutenção', async () => { for (const a of ['transientes', 'cache', 'produtos']) await must(admin, `/view/diagnostico/actions/${a}`, 'POST', { confirm: true }); });
await t('H01', 'relatório de pedidos', async () => { const v = await view('relatorio-vendas'); assert.equal(v.blocks[0].points.length, 30); assert(v.blocks[0].points.at(-1).value >= 7); });
await t('H02', 'relatório de estoque', async () => { assert((await view('relatorio-estoque')).blocks[1].rows.length > 0); });
await t('D01', 'indicadores por permissão', async () => { const v = await view('inicio'); assert(v.blocks.some((b) => b.title === 'Atendimento')); const editor = await new Client().login('editora'); const e = await must(editor, '/view/inicio'); assert(!e.blocks.some((b) => b.title === 'Atendimento')); });
await t('D02', 'alertas e atalhos', async () => { const v = await view('inicio'); assert(v.blocks.filter((b) => b.type === 'alerts').every((b) => b.items.every((i) => i.to))); });
await t('X01', 'extensão: recurso', async () => { const id = await create('lab-recados', { text: 'via SDK' }); await save('lab-recados', id, { text: 'via SDK 2' }); await del('lab-recados', id); const editor = await new Client().login('editora'); assert.equal((await editor.api('/r/lab-recados')).status, 403); });
await t('X02', 'extensão: widget', async () => { assert((await view('inicio')).blocks.some((b) => b.title === 'Widget de extensão')); });
await t('X03', 'extensão: configurações', async () => { assert.equal((await settings('lab-config', { phrase: 'ok' })).values.phrase, 'ok'); });
await t('F05', 'navegação por permissão', async () => { const manager = await new Client().login('gerente'); const ids = (await must(manager, '/schema')).screens.map((s) => s.id); assert(ids.includes('pedidos') && !ids.includes('plugins') && !ids.includes('rotas') && !ids.includes('legado')); });
await t('S07', 'sem segredos', async () => {
  const bodies = [await (await admin.raw('/dashboard/')).text(), JSON.stringify(await get('/r/usuarios/1')), JSON.stringify(await get('/r/usuarios')), JSON.stringify(await view('diagnostico'))].join('');
  assert(!/user_pass|\$wp\$|\$P\$|\$2y\$|DB_PASSWORD|AUTH_KEY|activation_key|session_tokens/.test(bodies));
});
await t('S02', 'sem tomada de conta pela tela de clientes', async () => {
  const cur = await get('/r/usuarios/1');
  const mixed = await create('usuarios', { login: `misto_${RUN}`, email: `misto-${RUN}@example.invalid`, role: 'editor' });
  const manager = await new Client().login('gerente');
  assert.equal((await manager.api('/r/clientes/1')).status, 404);
  assert.equal((await manager.api(`/r/clientes/${mixed}`, 'PUT', { values: { email: 'x@example.invalid' }, revision: cur.revision })).status !== 200, true);
});
await t('R05', 'administrador sem autorização não muda a proteção', async () => {
  const gestor = await new Client().login('gestor');
  const cur = (await gestor.api('/settings/rotas')).data;
  assert.equal((await gestor.api('/settings/rotas', 'PUT', { values: { protect: false, base: 'painel' }, revision: cur.revision })).status, 403);
});
await t('K01', 'regressão: trocar para percentual confere o valor gravado', async () => {
  const id = await create('cupons', { code: 'REG150', discount_type: 'fixed_cart', amount: '150' });
  const cur = await get(`/r/cupons/${id}`);
  assert.equal((await admin.api(`/r/cupons/${id}`, 'PUT', { values: { discount_type: 'percent' }, revision: cur.revision })).status, 422);
});
await t('P05', 'regressão: variação inválida não deixa gravação parcial', async () => {
  const cur = await get(`/r/produtos/${variable}`);
  const rows = cur.values.variations.map((v, i) => ({ ...v, regular_price: '77', sku: 'IGUAL' }));
  assert.equal((await admin.api(`/r/produtos/${variable}`, 'PUT', { values: { name: 'Parcial', variations: rows }, revision: cur.revision })).status, 422);
  const after = await get(`/r/produtos/${variable}`); assert.equal(after.values.name, cur.values.name); assert.equal(after.revision, cur.revision);
});
await t('P15', 'regressão: reverter não apaga mudança mais nova', async () => {
  const id = await create('produtos', { name: 'Reversão', regular_price: '10' });
  await save('produtos', id, { regular_price: '20' }); await save('produtos', id, { weight: '1' });
  assert.equal((await admin.api(`/r/produtos/${id}/actions/reverter`, 'POST', { values: {}, confirm: true })).status, 409);
});
await t('M04', 'regressão: cupom antigo no bloco não trava a edição do modelo', async () => {
  const coupon = await create('cupons', { code: 'VELHO10', amount: '10', status: 'publish' });
  const id = await create('modelos', { name: 'Com cupom' });
  await save('modelos', id, { blocks: [{ type: 'coupon', coupon__value: 'velho10' }] });
  await del('cupons', coupon);
  const r = await save('modelos', id, { subject: 'Novo assunto' });
  const again = await save('modelos', id, { blocks: [...r.values.blocks, { type: 'text', text__value: 'ok' }] });
  assert.equal(again.values.blocks[0].coupon__value, 'velho10');
});
await t('U02 R05', 'regressão: sem legado não se administra quem tem', async () => {
  const gestor = await new Client().login('gestor');
  const cur = (await gestor.api('/r/usuarios/1')).data;
  assert.equal((await gestor.api('/r/usuarios/1', 'PUT', { values: { email: 'tomado@example.invalid' }, revision: cur.revision })).status, 403);
});
await t('B02', 'regressão: horário de atendimento da data especial é preservado', async () => {
  const php = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
  await settings('unidade-registro', { exceptions: '12-24 09:00-13:00 Véspera' });
  php('$d = agce_business(); foreach ($d["locations"]["registro"]["exceptions"] as &$e) $e["service_hours"] = agce_business_ranges("10:00-11:00"); unset($e); $r = agce_business_save(["locations" => ["registro" => $d["locations"]["registro"]]]);');
  const before = php('echo wp_json_encode(agce_business()["locations"]["registro"]["exceptions"][0]["service_hours"]);');
  await settings('unidade-registro', { name: 'Registro' + ' ' });
  await settings('unidade-registro', { exceptions: '12-24 09:00-14:00 Véspera' });
  assert.equal(php('echo wp_json_encode(agce_business()["locations"]["registro"]["exceptions"][0]["service_hours"]);'), before);
  assert.notEqual(before, 'null');
});
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
await t('V01', 'painel de vendas: seis telas com filtros e sem erro', async () => {
  for (const id of ['vendas-resumo', 'vendas-origem', 'vendas-produtos', 'vendas-clientes', 'vendas-pagamento', 'vendas-horarios']) {
    for (const q of ['', '?periodo=ano&base=todos', '?periodo=custom&de=2026-01-01&ate=2026-03-31&comparar=nao', '?periodo=mes-passado']) {
      const r = await admin.api('/view/' + id + q); assert.equal(r.status, 200, id + q + ' ' + JSON.stringify(r.data).slice(0, 200));
      assert(r.data.filters.length >= 4 && r.data.blocks.length >= 3, id);
    }
  }
});
await t('V02', 'painel de vendas: pedidos e receita batem com o WooCommerce', async () => {
  const expected = JSON.parse(wp('$ids = wc_get_orders(["type"=>"shop_order","limit"=>-1,"status"=>["wc-processing","wc-completed","wc-on-hold"],"date_created"=>">=".strtotime("today -6 days"),"return"=>"objects"]); $net=0; foreach($ids as $o) $net += $o->get_total()-$o->get_total_refunded(); echo wp_json_encode(["n"=>count($ids),"net"=>round($net,2)]);'));
  const view = (await admin.api('/view/vendas-resumo?periodo=7d&comparar=nao')).data;
  const stats = Object.fromEntries(view.blocks.find((b) => b.type === 'stats').items.map((i) => [i.label, i.value]));
  assert.equal(String(expected.n), stats['Pedidos'].replace(/\./g, ''));
  const money = Number(stats['Receita líquida'].replace(/[^0-9,]/g, '').replace(',', '.'));
  assert(Math.abs(money - expected.net) < 0.01, `${money} != ${expected.net}`);
});
await t('V03', 'painel de vendas: origem vem da atribuição do pedido', async () => {
  wp('$o = wc_create_order(); $o->add_product(wc_get_products(["limit"=>1])[0], 1); $o->set_billing_email("origem@example.invalid"); $o->update_meta_data("_wc_order_attribution_source_type","utm"); $o->update_meta_data("_wc_order_attribution_utm_source","instagram"); $o->update_meta_data("_wc_order_attribution_utm_medium","social"); $o->update_meta_data("_wc_order_attribution_utm_campaign","dia-dos-namorados"); $o->calculate_totals(); $o->set_status("completed"); $o->save();');
  const view = (await admin.api('/view/vendas-origem?periodo=7d&comparar=nao')).data;
  const tables = Object.fromEntries(view.blocks.filter((b) => b.type === 'table').map((b) => [b.title, b]));
  assert(tables['Por canal'].rows.some((r) => r.cells[0] === 'Redes sociais'), 'canal');
  assert(tables['Por campanha (utm_campaign)'].rows.some((r) => r.cells[0] === 'dia-dos-namorados'), 'campanha');
  assert(tables['Por canal'].export === true);
});
await t('P20', 'cadastro guiado: etapas e criação com variações geradas', async () => {
  const blank = (await admin.api('/r/produtos/new')).data;
  assert.deepEqual(blank.wizard.steps.map((x) => x.id), ['basico', 'descricao', 'fotos', 'preco', 'atributos', 'entrega', 'variacoes', 'relacionados', 'revisao']);
  const id = (await admin.api('/r/produtos', 'POST', { values: { name: 'Camiseta guiada', type: 'variable', weight: '0.3', attributes: [{ name: 'Tamanho', options: ['P', 'M', 'G'], visible: true, variation: true }] } })).data.id;
  const rec = (await admin.api('/r/produtos/' + id)).data;
  assert.equal(rec.values.variations.length, 3);
  const rows = rec.values.variations.map((v, i) => ({ ...v, regular_price: '59.90', weight: i === 0 ? '0.25' : '', image: 0, stock_quantity: '5' }));
  const upd = await admin.api('/r/produtos/' + id, 'PUT', { values: { variations: rows }, revision: rec.revision });
  assert.equal(upd.status, 200, JSON.stringify(upd.data));
  const after = (await admin.api('/r/produtos/' + id)).data.values.variations;
  assert.equal(after[0].weight, '0.25'); assert(after.every((v) => v.regular_price === '59.90'));
  const bad = await admin.api('/r/produtos/' + id, 'PUT', { values: { variations: after.map((v) => ({ ...v, image: 999999 })) }, revision: (await admin.api('/r/produtos/' + id)).data.revision });
  assert.equal(bad.status, 422);
});
await t('F06', 'preferência de tema persiste', async () => { await must(admin, '/preferences', 'POST', { theme: 'dark' }); assert.equal((await get('/schema')).preferences.theme, 'dark'); await must(admin, '/preferences', 'POST', { theme: 'light' }); });
await t('F06B', 'cliente: papel WP, relação, pedidos e consentimento aparecem separados e nada é deduzido', async () => {
  const l = await get('/r/clientes?per_page=3'); assert.ok(l.items.length, 'sem clientes'); const d = await get('/r/clientes/' + l.items[0].id);
  const p = d.panels.find((x) => x.title === 'Situação desta conta'); assert.ok(p, 'painel'); assert.deepEqual(p.items.map((x) => x.label), ['Papel no WordPress', 'Relação comercial', 'Pedidos válidos', 'Consentimento de marketing']);
  const consent = p.items[3].value; assert.ok(['Consentiu', 'Revogado', 'Sem registro', 'Indisponível'].includes(consent), consent);
  assert.ok(!d.fields.some((f) => /papel|role/i.test(f.label)), 'papel não é editável aqui');
});
await t('F145', 'opções avançadas: salvar, recarregar, desfazer, recusar inválido e negar sem permissão', async () => {
  const r = await get('/settings/config-loja-avancado'), v = r.values; await settings('config-loja-avancado', { ...v, market: !v.market });
  assert.equal((await get('/settings/config-loja-avancado')).values.market, !v.market); await settings('config-loja-avancado', v); assert.equal((await get('/settings/config-loja-avancado')).values.market, v.market);
  const t0 = await get('/settings/impostos-opcoes'); const bad = await admin.api('/settings/impostos-opcoes', 'PUT', { values: { ...t0.values, total: 'xx' }, revision: t0.revision }); assert.equal(bad.status, 422);
  assert.equal((await get('/settings/impostos-opcoes')).values.total, t0.values.total, 'mudou apesar do erro');
  assert.equal((await (await new Client().login('editora')).api('/settings/config-loja-avancado')).status, 403);
});
await t('F06A', 'favoritos aceitam atalho de criar só onde a conta cria; telas sem criação e ids soltos são recusados', async () => {
  const schema = await get('/schema'); const prod = schema.screens.find((x) => x.id === 'produtos'); assert.equal(prod.create, true); assert.ok(prod.singular);
  const cfg = schema.screens.find((x) => x.type === 'settings'); assert.ok(cfg && !cfg.create, 'configuração não cria');
  await must(admin, '/preferences', 'POST', { favorites: [{ id: 'produtos' }, { id: 'produtos/novo' }] });
  assert.deepEqual((await get('/schema')).preferences.favorites.map((f) => f.id), ['produtos', 'produtos/novo']);
  for (const bad of [cfg.id + '/novo', 'inexistente/novo', 'produtos/novo/novo', '/novo']) assert.equal((await admin.api('/preferences', 'POST', { favorites: [{ id: bad }] })).status, 422, bad);
  await must(admin, '/preferences', 'POST', { favorites: [] });
});

const merge = fs.existsSync(RESULTS + '/api.json') && process.env.ONLY;
fs.writeFileSync(RESULTS + '/api.json', JSON.stringify({ url: URL_, at: new Date().toISOString(), results }, null, 1));
const failed = results.filter((r) => !r.ok);
console.log(`${results.length - failed.length}/${results.length} aprovados`);
for (const f of failed) console.log('FALHOU', f.ids.join(','), f.name, '::', f.error.replace(/\s+/g, ' ').slice(0, 260));
