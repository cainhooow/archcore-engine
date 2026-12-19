// Vitrine (laboratório; restaura o que grava): node tests/vitrine.mjs
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { Client } from './client.mjs';
const c = await new Client().login('admin');
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', (process.env.LAB_NAME||'mm-ap2')+'-web', 'php', '-r', 'require "/var/www/html/wp-load.php";' + code], { encoding: 'utf8' }).trim();
const curated = (at) => JSON.parse(wp(`echo wp_json_encode(\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::curated(${at ? `(new DateTime('${at}',wp_timezone()))->getTimestamp()` : 'null'}));`));
const get = async () => (await c.api('/settings/vitrine')).data;
const put = async (values) => c.api('/settings/vitrine', 'PUT', { values, revision: (await get()).revision });
const before = (await get()).values;
const ids = JSON.parse(wp(`echo wp_json_encode(wc_get_products(['status'=>'publish','stock_status'=>'instock','visibility'=>'catalog','limit'=>3,'return'=>'ids']));`));
assert.equal(ids.length, 3, 'laboratório sem 3 produtos disponíveis');
try {
  assert.ok((await put({ products: [ids[1], ids[0]], scheduled: [ids[2]], start: '2027-01-10T08:00', end: '2027-01-12T08:00' })).status < 300);
  assert.deepEqual(curated('2027-01-09T12:00'), [ids[1], ids[0]]);
  assert.deepEqual(curated('2027-01-11T12:00'), [ids[2]]);
  assert.deepEqual(curated('2027-01-13T12:00'), [ids[1], ids[0]]);
  assert.equal((await put({ end: '2027-01-01T08:00' })).status, 422);
  const order = JSON.parse(wp(`echo wp_json_encode(array_map(fn($p)=>$p->get_id(),\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::query(['source'=>'curated','limit'=>8,'term'=>''])));`));
  assert.deepEqual(order, [ids[1], ids[0]], 'ordem escolhida');
  const keep = (await get()).values.collections;
  try {
    assert.ok((await put({ collections: [{ title: 'Look da semana QA', slug: '', products: [ids[2], ids[0]], scheduled: [], start: '', end: '' }] })).status < 300);
    assert.equal((await get()).values.collections[0].slug, 'look-da-semana-qa');
    const col = JSON.parse(wp(`echo wp_json_encode(array_map(fn($p)=>$p->get_id(),\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::query(['source'=>'curated','limit'=>8,'term'=>'look-da-semana-qa'])));`));
    assert.deepEqual(col, [ids[2], ids[0]], 'coleção chega à vitrine');
    assert.deepEqual(curated('2027-01-09T12:00'), [ids[1], ids[0]], 'seleção atual preservada');
    assert.equal((await put({ collections: [{ title: '', slug: 'x', products: [] }] })).status, 422);
    assert.equal((await get()).values.collections.length, 1, 'erro não apaga');
  } finally { await put({ collections: keep }); }
  console.log('vitrine OK', order.length, 'com coleções');
} finally { await put({ products: before.products, scheduled: before.scheduled, start: before.start, end: before.end }); }
