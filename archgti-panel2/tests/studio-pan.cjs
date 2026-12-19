/* Pan do canvas: arrastar a área vazia rola o palco; arrastar sobre o conteúdo não rola. */
const assert=require('assert/strict');const {chromium}=require('../web/node_modules/@playwright/test');
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(r,m='GET',b)=>{const x=await c.raw('/wp-json/archcore/v1'+r,{method:m,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:b?JSON.stringify(b):undefined});return x.json()};
const id=(await core('/layouts','POST',{title:'QA pan',kind:'section'})).id;await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root:{id:'root',type:'container',props:{},children:[{id:'title',type:'heading',props:{text:'T'},children:[]}]}}});
const b=await chromium.launch();let fails=0;const ctx=await b.newContext({viewport:{width:900,height:700}});await ctx.addCookies([...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path})));const p=await ctx.newPage();
try{await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForSelector('html[data-ac-ready="1"]');
await p.evaluate(()=>{window.__archcore.zoom=2;const s=document.querySelector('.stage');s.style.width='2400px';s.style.height='2400px';document.querySelector('.center').scrollTo(0,0)});
const bx=await p.locator('.center').boundingBox();const x=bx.x+bx.width-6,y=bx.y+bx.height/2;
await p.mouse.move(x,y);await p.mouse.down();await p.mouse.move(x-5,y-120,{steps:4});await p.mouse.up();
const st=await p.evaluate(()=>document.querySelector('.center').scrollTop);assert(st>=100,'não rolou: '+st);
assert.equal(await p.evaluate(()=>document.querySelector('.center').classList.contains('panning')),false);
console.log('OK Pan por arraste da área vazia')}catch(e){fails++;console.log('FAIL',e.message.slice(0,300))}
await b.close();await core('/layouts/'+id,'DELETE').catch(()=>{});process.exit(fails?1:0)})().catch(e=>{console.error(e);process.exit(1)});
