/* Dashboard pessoal, Análises e barra inferior: fluxo real no laboratório, com capturas para comparar com o blueprint. */
const assert=require('node:assert'),path=require('path'),fs=require('fs');const ROOT=path.resolve(__dirname,'..');
const pw=require(ROOT+'/web/node_modules/@playwright/test');
(async()=>{const {Client,URL_,RESULTS}=await import(ROOT+'/tests/client.mjs');let fails=0;const shots=RESULTS+'/workspaces';fs.mkdirSync(shots,{recursive:true});
const t=async(n,f)=>{try{await f();console.log('ok  ',n)}catch(e){fails++;console.log('FAIL',n,e.message.slice(0,400))}};
const a=await new Client().login('admin'),b=await new Client().login('admin');
const b0=await pw.chromium.launch();
const page=async(c,w,h,mobile)=>{const ctx=await b0.newContext({locale:'pt-BR',viewport:{width:w,height:h},isMobile:mobile,hasTouch:mobile});const u=new URL(URL_);await ctx.addCookies([...c.jar.values()].map(k=>({name:k.name,value:k.value,domain:u.hostname,path:k.path})));const p=await ctx.newPage();p.errors=[];p.on('pageerror',e=>p.errors.push(e.message));p.on('console',m=>{if(m.type()==='error')console.log('CONSOLE',m.text().slice(0,400))});return p};
await a.api('/preferences','POST',{widgets:[],theme:'light'});
const p=await page(a,390,844,true);const js=[];p.on('response',r=>{if(r.url().endsWith('.js')&&r.url().includes('/dist/'))js.push(r.url().split('/').pop())});
await t('início: saudação, indicadores reais e só o necessário carregado',async()=>{await p.goto(URL_+'/dashboard/',{waitUntil:'networkidle'});await p.getByRole('heading',{name:/^(Bom dia|Boa tarde|Boa noite), /}).waitFor();
 await p.getByText('Vendas líquidas').waitFor();await p.getByRole('heading',{name:'Central de atenção'}).waitFor();assert(!js.some(f=>/^(screens|Analytics|Palette|telas)-/.test(f)),js.join())});
await t('indicador bate com o serviço de análises',async()=>{const d=(await a.api('/view/painel?periodo=30d')).data.blocks.find(x=>x.id==='kpis').items;const r=(await a.api('/view/vendas-resumo?periodo=30d')).data.blocks.find(x=>x.type==='stats').items;
 for(const [i,label] of [[0,'Receita líquida'],[1,'Pedidos'],[2,'Ticket médio']])assert.equal(d[i].value,r.find(x=>x.label===label).value,label)});
await p.screenshot({path:shots+'/inicio-390.png',fullPage:true});
await t('personalizar: ocultar bloco acompanha a conta em outra sessão e restaura',async()=>{await p.getByRole('button',{name:'Personalizar painel'}).tap();await p.getByRole('checkbox',{name:'Pedidos recentes'}).uncheck();await p.getByRole('button',{name:'Salvar'}).tap();
 await p.waitForTimeout(600);const q=await page(b,1366,900,false);await q.goto(URL_+'/dashboard/',{waitUntil:'networkidle'});assert.equal(await q.getByRole('heading',{name:'Pedidos recentes'}).count(),0);await q.screenshot({path:shots+'/inicio-1366-oculto.png'});
 await q.getByRole('button',{name:'Personalizar painel'}).click();await q.getByRole('button',{name:'Restaurar padrão'}).click();await q.getByRole('button',{name:'Salvar'}).click();await q.getByRole('heading',{name:'Pedidos recentes'}).waitFor();await q.screenshot({path:shots+'/inicio-1366.png',fullPage:true});
 assert.equal((await a.api('/preferences','POST',{widgets:[{id:'nada'}]})).status,422)});
const nav=p.getByRole('navigation',{name:'Atalhos'});
await t('barra inferior tem os cinco destinos e Análises abre o espaço unificado',async()=>{assert.deepEqual((await nav.locator('a,button').allTextContents()),['Início','Pedidos','Produtos','Análises','Mais']);
 await nav.getByRole('link',{name:'Análises'}).tap();await p.getByRole('heading',{name:'Desempenho comercial'}).waitFor();await p.getByText('Receita líquida').first().waitFor();await p.getByText('Faturamento bruto').waitFor();await p.screenshot({path:shots+'/analises-390.png',fullPage:true})});
await t('filtro de período vale em todas as abas',async()=>{await p.getByLabel('Período').selectOption('90d');await p.waitForURL(/periodo=90d/);const tabs=p.getByRole('navigation',{name:'Análises'});
 for(const [name,expect] of [['Produtos','Marcas'],['Clientes','Taxa de recompra'],['Aquisição','Google Analytics e Merchant Center'],['Pagamento e entrega','Cupons usados']]){await tabs.getByRole('link',{name}).tap();await p.getByText(expect).first().waitFor({timeout:15000}).catch(async()=>{throw new Error(name+': '+(await p.locator('main').innerText()).slice(0,300))});assert.match(p.url(),/periodo=90d/,name);
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'rolagem lateral em '+name);await p.screenshot({path:shots+'/analises-'+name[0]+name.length+'-390.png'})}
 await p.getByRole('heading',{name:'Outros relatórios'}).waitFor()});
await t('Marketing continua alcançável por Mais e telas pesadas carregam sob demanda',async()=>{await nav.getByRole('button',{name:'Mais'}).tap();await p.getByRole('button',{name:'Marketing'}).waitFor();await nav.getByRole('button',{name:'Mais'}).tap();await nav.getByRole('link',{name:'Pedidos'}).tap();await p.waitForURL(/pedidos/);await p.getByRole('heading',{name:'Pedidos',level:1}).waitFor();assert(js.some(f=>f.startsWith('screens-')))});
await t('temas escuro e computador sem erro',async()=>{await a.api('/preferences','POST',{theme:'dark'});const q=await page(a,1366,900,false);for(const [u,n] of [['/dashboard/','inicio'],['/dashboard/analises','analises']]){await q.goto(URL_+u,{waitUntil:'networkidle'});await q.screenshot({path:shots+'/'+n+'-1366-escuro.png',fullPage:true})}assert.deepEqual([...p.errors,...q.errors],[]);await a.api('/preferences','POST',{theme:'system'})});
await b0.close();console.log('js inicial:',js.slice(0,6).join(' '));process.exit(fails?1:0)})();
