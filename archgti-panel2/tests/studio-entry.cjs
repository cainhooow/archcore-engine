/* O Studio é alcançável pelo menu no computador e no celular: node tests/studio-entry.cjs */
const path=require('path'),assert=require('assert');const ROOT=path.resolve(__dirname,'..');const {chromium,devices}=require(path.join(ROOT,'web/node_modules/@playwright/test'));
(async()=>{const {Client,URL_}=await import(path.join(ROOT,'tests/client.mjs'));const c=await new Client().login('admin');const u=new URL(URL_);const b=await chromium.launch();
for(const [name,opt] of [['mobile',devices['Pixel 7']],['desktop',{viewport:{width:1366,height:900}}]]){const x=await b.newContext({...opt,locale:'pt-BR'});await x.addCookies([...c.jar.values()].map(k=>({name:k.name,value:k.value,domain:u.hostname,path:k.path})));const p=await x.newPage();p.setDefaultTimeout(10000);
 await p.goto(URL_+'/dashboard/',{waitUntil:'networkidle'});if(name==='mobile')await p.getByRole('navigation',{name:'Atalhos'}).getByRole('button',{name:'Mais'}).tap();
 await p.getByRole('navigation',{name:'Principal'}).getByRole('link',{name:'Studio (editar a loja)'}).first().click();await p.waitForURL(/estudio\/layout/);await p.waitForLoadState('networkidle');assert.match(await p.title(),/Studio/);console.log('ok',name);await x.close();}
await b.close();})().catch(e=>{console.error('FALHA',e.message);process.exit(1)});
