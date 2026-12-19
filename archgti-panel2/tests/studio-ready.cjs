/* Prontidão determinística do Studio: sem esperas fixas; interação imediata após o sinal de pronto. */
const path=require('path');const assert=require('assert/strict');const {chromium}=require('../web/node_modules/@playwright/test');
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(route,method='GET',body)=>{const r=await c.raw('/wp-json/archcore/v1'+route,{method,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});const d=await r.json();assert(r.ok,JSON.stringify(d));return d};
const doc={schema:1,kind:'section',root:{id:'root',type:'container',props:{gap:'16'},children:[{id:'title',type:'heading',props:{text:'Título original'},children:[]}]}};
const id=(await core('/layouts','POST',{title:'QA prontidão',kind:'section'})).id;await core('/layouts/'+id,'PUT',{document:doc});await core('/layouts/'+id+'/publish','POST',{});
const b=await chromium.launch();let fails=0;const t=async(n,f)=>{try{await f();console.log('OK',n)}catch(e){fails++;console.log('FAIL',n,e.message.slice(0,300))}};
const mk=async(delay)=>{const ctx=await b.newContext({viewport:{width:1366,height:900},locale:'pt-BR'});await ctx.addCookies([...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path})));
 if(delay)await ctx.route(/archcore|preview|layouts|components|presets|terms/,async r=>{await new Promise(s=>setTimeout(s,delay));r.continue()});return [ctx,await ctx.newPage()]};
const open=async p=>{await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForSelector('html[data-ac-ready="1"]')};
const pick=async p=>{await p.frameLocator('#cv').locator('[data-acn=title]').click();await p.waitForFunction(()=>window.__archcore.sel==='title');assert.equal(await p.locator('#insp h3').innerText(),'Título');assert.equal(await p.evaluate(()=>window.__archcore.sel),'title')};
await t('Clique imediato após o sinal de pronto (10 inicializações)',async()=>{const [x,p]=await mk(0);for(let i=0;i<10;i++){await open(p);await pick(p);await p.evaluate(()=>{window.__archcore.sel=null});}await x.close()});
await t('Rede lenta (700 ms por requisição): pronto só quando tudo carregou',async()=>{const [x,p]=await mk(700);await open(p);assert(await p.evaluate(()=>{const e=document.getElementById('acs-splash');return !e||e.classList.contains('out')}),'abertura ainda visível');await pick(p);await x.close()});
await t('Inicializações em sequência na mesma aba',async()=>{const [x,p]=await mk(0);for(let i=0;i<5;i++){await open(p);await pick(p);await p.reload();}await x.close()});
await t('Revisão obsoleta do canvas é ignorada (sem espera fixa)',async()=>{const [x,p]=await mk(0);await open(p);await p.evaluate(()=>{const S=window.__archcore;window.__r0=S.frameRev;window.postMessage({ac:'ready',rev:S.frameRev-1},'*')});assert.equal(await p.evaluate(()=>document.documentElement.dataset.acReady),'1');
 const rev=await p.evaluate(()=>{const S=window.__archcore;S.cvRev=0;window.dispatchEvent(new MessageEvent('message',{data:{ac:'ready',rev:S.frameRev-1},source:document.getElementById('cv').contentWindow}));return [S.cvRev,S.frameRev]});assert.equal(rev[0],0,'revisão antiga aceita');await x.close()});
await t('Prontidão cai e volta após edição, com prévia mais recente vencendo',async()=>{const [x,p]=await mk(250);await open(p);await p.evaluate(()=>{const S=window.__archcore;S.cur&&0});
 await p.locator('#cv').waitFor();await p.frameLocator('#cv').locator('[data-acn=title]').click();await p.waitForFunction(()=>window.__archcore.sel==='title');
 for(const v of ['A','AB','ABC']){const f=p.locator('#insp input[type=text]').first();await f.fill('Texto '+v);await f.press('Tab')}
 await p.waitForSelector('html[data-ac-ready="1"]');const h=await p.frameLocator('#cv').locator('[data-acn=title]').innerText();assert.equal(h.trim(),'Texto ABC');await x.close()});
await t('Falha da prévia: estado de erro, sem ficar preso',async()=>{const [x,p]=await mk(0);await x.route('**/preview',r=>r.abort());await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForSelector('html[data-ac-ready="err"]');await x.close()});
await b.close();await core('/layouts/'+id,'DELETE').catch(()=>{});process.exit(fails?1:0)})().catch(e=>{console.error(e);process.exit(1)});
