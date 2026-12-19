/* Sessão expirada no salvamento: diálogo dedicado, rascunho preservado e recuperado ao reabrir. */
const assert=require('assert/strict');const {chromium}=require('../web/node_modules/@playwright/test');
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(r,m='GET',b)=>{const x=await c.raw('/wp-json/archcore/v1'+r,{method:m,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:b?JSON.stringify(b):undefined});return x.json()};
const id=(await core('/layouts','POST',{title:'QA sessão',kind:'section'})).id;await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root:{id:'root',type:'container',props:{},children:[{id:'title',type:'heading',props:{text:'Original'},children:[]}]}}});
const b=await chromium.launch();let fails=0;const ctx=await b.newContext({viewport:{width:1366,height:900}});await ctx.addCookies([...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path})));const p=await ctx.newPage();
try{await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForSelector('html[data-ac-ready="1"]');
await p.route(new RegExp('/archcore/v1/layouts/'+id+'$'),r=>r.request().method()==='PUT'?r.fulfill({status:401,contentType:'application/json',body:'{"code":"rest_cookie_invalid_nonce","message":"expirou"}'}):r.continue());
await p.frameLocator('#cv').locator('[data-acn=title]').click();await p.waitForFunction(()=>window.__archcore.sel==='title');
const f=p.locator('#insp input[type=text]').first();await f.fill('Editado offline');await f.press('Tab');
await p.waitForSelector('#ac-exp[open]',{timeout:8000});
assert.match(await p.locator('#ac-exp').innerText(),/sessão expirou/);
const raw=await p.evaluate(i=>localStorage.getItem('acDraft:'+i),id);assert(raw&&raw.includes('Editado offline'),'rascunho não guardado');
console.log('OK Sessão expirada: diálogo + rascunho local');
 await p.unroute(new RegExp('/archcore/v1/layouts/'+id+'$'));let msg='';p.on('dialog',async d=>{if(d.type()==='confirm'){msg=d.message();await d.accept()}else if(d.type()==='beforeunload')await d.accept();else await d.dismiss()});
 await p.reload();await p.waitForSelector('html[data-ac-ready="1"]');await p.waitForFunction(()=>window.__archcore.doc.root.children[0].props.text==='Editado offline',null,{timeout:8000});
 assert.match(msg,/não chegaram ao servidor/);await p.waitForFunction(()=>/salvo/i.test(window.__archcore.status),null,{timeout:10000});
 const live=await core('/layouts/'+id);assert.equal((live.draft||live.live).root.children[0].props.text,'Editado offline');
 console.log('OK Recuperação ponta a ponta: confirma, restaura e grava no servidor')}catch(e){fails++;console.log('FAIL',e.message.slice(0,300))}
await b.close();await core('/layouts/'+id,'DELETE').catch(()=>{});process.exit(fails?1:0)})().catch(e=>{console.error(e);process.exit(1)});
