// Resumo acima das listas: contagens iguais ao total da própria lista filtrada.
import assert from 'node:assert/strict';
import { Client } from './client.mjs';
const a = await new Client().login('admin');
let fails = 0;
for (const id of ['pedidos', 'produtos', 'clientes']) {
  const list = (await a.api('/r/' + id)).data;
  if (!list.summary?.length) { console.log('FAIL', id, 'sem resumo'); fails++; continue; }
  for (const card of list.summary) {
    const q = new URLSearchParams(Object.entries(card.set).filter(([, v]) => v));
    const total = (await a.api(`/r/${id}?${q}`)).data.total;
    try { assert.equal(String(total), card.value); console.log('ok  ', id, card.label, total); } catch { fails++; console.log('FAIL', id, card.label, 'cartão', card.value, 'lista', total); }
  }
}
process.exit(fails ? 1 : 0);
