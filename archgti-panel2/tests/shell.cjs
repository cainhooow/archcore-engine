/* Casca: favoritos por conta (duas sessões), permissão no favorito/busca, classificação de clientes. */
const assert=require('node:assert'),path=require('path');const ROOT=path.resolve(__dirname,'..');
(async()=>{const {Client}=await import(ROOT+'/tests/client.mjs');let fails=0;
const t=async(n,f)=>{try{await f();console.log('ok  ',n)}catch(e){fails++;console.log('FAIL',n,e.message.slice(0,300))}};
const a=await new Client().login('admin'),b=await new Client().login('admin');
const before=(await a.api('/schema')).data.preferences.favorites??[];
await t('favoritos e nome acompanham a conta em outra sessão',async()=>{assert.equal((await a.api('/preferences','POST',{favorites:[{id:'pedidos',label:' <b>Fila</b> '},{id:'produtos'}]})).status,200);
 assert.deepEqual((await b.api('/schema')).data.preferences.favorites,[{id:'pedidos',label:'Fila'},{id:'produtos'}])});
await t('favorito inexistente ou malformado é recusado',async()=>{for(const favorites of [[{id:'nao-existe'}],['pedidos'],'x'])assert.equal((await a.api('/preferences','POST',{favorites})).status,422)});
await t('tema continua salvando; campo estranho é recusado',async()=>{assert.equal((await a.api('/preferences','POST',{theme:'system'})).status,200);assert.equal((await a.api('/preferences','POST',{outro:1})).status,422)});
await t('toda tela tem área de trabalho conhecida',async()=>{const ok=['visao','vendas','entrega','catalogo','clientes','marketing','analises','loja','config','tecnica'];for(const s of (await a.api('/schema')).data.screens)assert(ok.includes(s.workspace),s.id)});
await t('clientes: relação vem da compra, consentimento não é deduzido',async()=>{const r=(await a.api('/r/clientes?per_page=50')).data;for(const i of r.items){assert(['Comprador','Sem compras'].includes(i.kind));assert.equal(i.kind==='Comprador',+i.orders>0);assert(['Consentiu','Revogado','Sem registro','Indisponível'].includes(i.consent))}
 const none=(await a.api('/r/clientes?kind=none&per_page=50')).data.items;assert(none.every(i=>i.kind==='Sem compras'))});
await a.api('/preferences','POST',{favorites:before});
process.exit(fails?1:0)})();
