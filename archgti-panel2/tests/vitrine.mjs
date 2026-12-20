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

// MUNDO-168: variação, fixados com preenchimento automático, rascunho e prévia.
{
  const variation = +wp(`$v=wc_get_products(['type'=>'variation','status'=>'publish','stock_status'=>'instock','limit'=>-1,'return'=>'ids']); $v=array_values(array_filter($v,fn($i)=>($q=wc_get_product(wp_get_post_parent_id($i)))&&$q->get_status()==='publish'&&in_array($q->get_catalog_visibility(),['visible','catalog'],true))); if(!$v){$p=new WC_Product_Variable();$p->set_name('QA variável');$p->set_status('publish');$a=new WC_Product_Attribute();$a->set_name('Tamanho');$a->set_options(['M']);$a->set_variation(true);$a->set_visible(true);$p->set_attributes([$a]);$p->save();$x=new WC_Product_Variation();$x->set_parent_id($p->get_id());$x->set_attributes(['tamanho'=>'M']);$x->set_regular_price('10');$x->save();$v=[$x->get_id()];} echo $v[0];`);
  const names = (slug) => JSON.parse(wp(`$c=\\ArchGTi\\MundoM\\Core\\Layout\\Collections::find('${slug}'); $ids=\\ArchGTi\\MundoM\\Core\\Layout\\Collections::ids('${slug}'); $f=$c&&empty($c['draft'])?($c['fill']??''):''; echo wp_json_encode(array_map(fn($p)=>$p->get_id(),$ids?\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::picked($ids,['status'=>'publish','limit'=>4,'stock_status'=>'instock','visibility'=>'catalog'],$f):[]));`));
  const start = (await get()).values;
  const row = (slug, extra) => ({ title: 'QA ' + slug, slug, products: [variation], scheduled: [], start: '', end: '', ...extra });
  let r = await put({ ...start, collections: [row('qa-fixo', { fill: 'recent', draft: false }), row('qa-rasc', { draft: true, fill: '' })] });
  assert.equal(r.status, 200, JSON.stringify(r.data).slice(0, 300));
  const shown = names('qa-fixo'); assert.equal(shown[0], variation, 'a variação fixada não veio primeiro'); assert.ok(shown.length > 1, 'não completou com automáticos');
  assert.deepEqual(names('qa-rasc'), [], 'rascunho apareceu na loja');
  const view = (await get()).values.collections;
  assert.match(view.find((x) => x.slug === 'qa-rasc').preview, /Rascunho/); assert.ok(view.find((x) => x.slug === 'qa-fixo').preview.length > 3);
  const found = (await c.api(`/lookup/sellables?ids=${variation}`)).data;
  assert.ok(JSON.stringify(found).includes(String(variation)), 'a busca não devolve a variação');
  assert.equal((await put({ ...start, collections: start.collections ?? [] })).status, 200);
  console.log('vitrine: variação, fixados + automáticos, rascunho e prévia ok');
}

// Variação de produto não publicado nunca aparece.
{
  const hidden = +wp(`$p=new WC_Product_Variable();$p->set_name('QA oculto');$p->set_status('draft');$p->save();$x=new WC_Product_Variation();$x->set_parent_id($p->get_id());$x->set_regular_price('10');$x->set_status('publish');$x->save();echo $x->get_id();`);
  assert.equal(wp(`echo count(\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::picked([${hidden}],['status'=>'publish','limit'=>4,'stock_status'=>'instock','visibility'=>'catalog']));`), '0');
  wp(`$x=wc_get_product(${hidden});$p=wc_get_product($x->get_parent_id());$x->delete(true);$p->delete(true);`);
  console.log('vitrine: variação de produto não publicado fica fora');
}

// MUNDO-170: repetição, calendário e limpeza de cache da próxima virada.
{
  const start = (await get()).values;
  const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
  const row = { title: 'QA agenda', slug: 'qa-agenda', products: [ids[0]], scheduled: [ids[1]], start: day(2) + 'T09:00', end: day(2) + 'T18:00', repeat: 'weekly', fill: '', draft: false };
  assert.equal((await put({ ...start, collections: [row] })).status, 200);
  const rows = (await c.api('/view/calendario-vitrine')).data.blocks[0].rows.map((r) => r.cells);
  assert.ok(rows.filter((r) => r[1] === 'QA agenda').length >= 20, 'repetição semanal não aparece nos 90 dias');
  assert.match(rows[0][0], /09:00/);
  assert.ok(+wp(`echo wp_next_scheduled('archpanel2_vitrine_collection',['qa-agenda','start']);`) > Date.now() / 1000, 'sem limpeza agendada');
  assert.ok((await put({ ...(await get()).values, collections: [{ ...row, end: '' }] })).status >= 400, 'repetição sem fim aceita');
  assert.equal((await put({ ...(await get()).values, collections: start.collections ?? [] })).status, 200);
  console.log('vitrine: repetição, calendário e agendamento ok');
}

// MUNDO-168: o cartão de uma variação fixada leva o preço e o botão daquela variação.
{
  const out = wp(`$v=wc_get_products(['type'=>'variation','status'=>'publish','stock_status'=>'instock','limit'=>-1]); foreach($v as $x){ $q=wc_get_product($x->get_parent_id()); if($q&&$q->get_status()==='publish'&&!in_array('',$x->get_attributes(),true)&&$x->is_purchasable()){ $h=\\ArchGTi\\MundoM\\Core\\Layout\\Storefront::card($x,['quick'=>true]); echo (str_contains($h,'data-ac-add="'.$x->get_id().'"')?'botao':'sem-botao').' '.(str_contains($h,'woocommerce-Price-amount')?'preco':'sem-preco').' '.(str_contains($h,esc_url($x->get_permalink()))?'link':'sem-link'); break; } }`);
  assert.equal(out, 'botao preco link', out);
  console.log('vitrine: cartão de variação ok');
}

// MUNDO-169: look com peça obrigatória, opcional, substituta da mesma categoria e período.
{
  const made = JSON.parse(wp(`$cat=wp_insert_term('QA look '.uniqid(),'product_cat')['term_id']; $ids=[]; foreach(['camisa','calca','reserva'] as $n){$p=new WC_Product_Simple();$p->set_name('QA '.$n);$p->set_status('publish');$p->set_regular_price('50');$p->set_category_ids([$cat]);$p->save();$ids[]=$p->get_id();} echo wp_json_encode($ids);`));
  const [shirt, trousers, spare] = made;
  const start = (await get()).values;
  const row = { title: 'QA conjunto', slug: 'qa-conjunto', products: [shirt, trousers], optional: [trousers], swaps: [spare], scheduled: [], start: '', end: '', repeat: '', fill: '', draft: false, from: '', until: '', cover: 0 };
  const html = () => wp(`$c=\\ArchGTi\\MundoM\\Core\\Layout\\Collections::find('qa-conjunto'); echo wp_json_encode(array_map(fn($r)=>[$r['product']->get_id(),$r['required']],\\ArchGTi\\MundoM\\Core\\Layout\\Commerce::look($c)));`);
  assert.equal((await put({ ...start, collections: [row] })).status, 200);
  assert.deepEqual(JSON.parse(html()), [[shirt, true], [trousers, false]]);
  wp(`$p=wc_get_product(${shirt});$p->set_stock_status('outofstock');$p->save();`);
  assert.deepEqual(JSON.parse(html()), [[spare, true], [trousers, false]], 'substituta não assumiu');
  wp(`$p=wc_get_product(${spare});$p->set_stock_status('outofstock');$p->save();`);
  assert.deepEqual(JSON.parse(html()), [], 'look sem peça obrigatória apareceu');
  assert.equal((await put({ ...(await get()).values, collections: [{ ...row, from: '2030-01-01T00:00' }] })).status, 200);
  assert.equal((await get()).values.collections[0].state, 'Agendado');
  wp(`foreach([${made}] as $i) wc_get_product($i)->delete(true);`);
  assert.equal((await put({ ...(await get()).values, collections: start.collections ?? [] })).status, 200);
  console.log('vitrine: look, substituta e período ok');
}

// Virada agendada de verdade: o cron dispara, o cache é limpo e a loja muda nos dois limites (aparece e sai).
{
  const web = (process.env.LAB_NAME || 'mm-ap2') + '-web', mu = '/var/www/html/wp-content/mu-plugins/zz-qa-purge.php';
  execFileSync('docker', ['exec', '-i', web, 'sh', '-c', `cat > ${mu}`], { input: "<?php add_action('litespeed_purge_all', static function () { update_option('qa_purges', (int) get_option('qa_purges') + 1, false); });" });
  const start = (await get()).values;
  try {
    const [from, until] = JSON.parse(wp(`echo wp_json_encode([wp_date('Y-m-d\\\\TH:i', time()+90), wp_date('Y-m-d\\\\TH:i', time()+150)]);`));
    const row = { title: 'QA virada', slug: 'qa-virada', products: [ids[0]], scheduled: [], start: '', end: '', repeat: '', fill: '', draft: false, from, until, optional: [], swaps: [], cover: 0 };
    assert.equal((await put({ ...start, collections: [row] })).status, 200);
    const shown = () => wp(`echo count(\\ArchGTi\\MundoM\\Core\\Layout\\Collections::ids('qa-virada'));`);
    assert.equal(shown(), '0', 'apareceu antes do começo');
    for (const [edge, at, expected] of [['from', from, '1'], ['until', until, '0']]) {
      const due = +wp(`echo (new DateTime('${at}', wp_timezone()))->getTimestamp();`);
      assert.equal(+wp(`echo wp_next_scheduled('archpanel2_vitrine_collection', ['qa-virada', '${edge}']);`), due, 'limpeza não agendada em ' + edge);
      const purges = +wp(`echo (int) get_option('qa_purges');`);
      // A limpeza pode rodar pelo cron que o próprio WordPress dispara ou pela chamada abaixo: conta o antes já aqui.
      await new Promise((r) => setTimeout(r, Math.max(0, due * 1000 - Date.now()) + 3000));
      execFileSync('docker', ['exec', '-u', 'www-data', web, 'php', '-r', 'define("DOING_CRON", true); require "/var/www/html/wp-load.php"; foreach (wp_get_ready_cron_jobs() as $t => $hooks) foreach ($hooks as $hook => $events) if ($hook === "archpanel2_vitrine_collection") foreach ($events as $e) { wp_unschedule_event($t, $hook, $e["args"]); do_action_ref_array($hook, $e["args"]); }']);
      assert.ok(+wp(`echo (int) get_option('qa_purges');`) > purges, 'cache não foi limpo em ' + edge);
      assert.equal(shown(), expected, 'loja não mudou em ' + edge);
    }
  } finally {
    await put({ ...(await get()).values, collections: start.collections ?? [] });
    execFileSync('docker', ['exec', web, 'rm', '-f', mu]); wp(`delete_option('qa_purges');`);
  }
  console.log('vitrine: viradas agendadas limpam o cache e mudam a loja');
}
