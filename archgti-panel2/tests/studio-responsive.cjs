const assert=require('assert/strict');const {chromium}=require('../web/node_modules/@playwright/test');
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(route,method='GET',body)=>{const r=await c.raw('/wp-json/archcore/v1'+route,{method,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});const d=await r.json();assert(r.ok,JSON.stringify(d));return d};
const {id}=await core('/layouts','POST',{title:'QA responsivo sintético',kind:'section'});
await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root:{id:'root',type:'container',props:{gap:'32'},children:[]}}});
const comps=(await core('/components')).components;const key=Object.keys(comps.container.props).find(k=>k==='gap');assert(comps.container.props[key].responsive,'gap responsivo');
const b=await chromium.launch(),ctx=await b.newContext({viewport:{width:1920,height:1000},locale:'pt-BR'});await ctx.addCookies([...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path})));const p=await ctx.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));
try{await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForFunction(()=>window.__archcore?.cur);
const open=async dev=>{await p.locator('.tools .devs').getByRole('button',{name:{tablet:'Tablet',mobile:'Celular'}[dev],exact:true}).click();await p.getByRole('button',{name:'Camadas',exact:true}).click();await p.locator('.tree .row').first().click()};
const gap=p.locator('#insp .fld').filter({hasText:/^Espaço entre itens/}).locator('input,select');const note=p.locator('#insp .inh').first();
const set=async v=>{if(await gap.evaluate(e=>e.tagName)==='SELECT')await gap.selectOption(v);else{await gap.fill(v);await gap.press('Tab')}};
const all=p.locator('#insp');
await open('mobile');assert.equal(await gap.inputValue(),'32');assert.match(await all.innerText(),/Herdado do computador/);
await open('tablet');await set('16');assert.match(await all.innerText(),/Sobrescrita ativa/);
await open('mobile');assert.equal(await gap.inputValue(),'16');assert.match(await all.innerText(),/Herdado do tablet/);
await set('8');await p.getByRole('button',{name:'Voltar ao do tablet'}).click();assert.equal(await gap.inputValue(),'16');
assert.deepEqual(await p.evaluate(()=>window.__archcore.doc.root.responsive),{tablet:{gap:'16'}});
assert.deepEqual(errors,[]);console.log('OK studio responsivo 6/6')}
finally{await b.close();await core('/layouts/'+id,'DELETE').catch(()=>console.log('limpeza: layout',id,'ficou no laboratório'))}
})().catch(e=>{console.error('FAIL',e.message.slice(0,500));process.exit(1)});
