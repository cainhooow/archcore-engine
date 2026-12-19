/* Blueprint Studio v1.0: barra sem compressão, alvos de toque, widgets novos, prévia, bloqueio e capturas. */
const assert=require('assert/strict'),fs=require('fs');const {chromium}=require('../web/node_modules/@playwright/test');
const OUT=process.env.SHOTS||'../../.codex-work/2026-12-08-rc23/shots';fs.mkdirSync(OUT,{recursive:true});
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(route,method='GET',body)=>{const r=await c.raw('/wp-json/archcore/v1'+route,{method,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});const d=await r.json();assert(r.ok,JSON.stringify(d));return d};
const media=await (await c.raw('/wp-json/wp/v2/media?media_type=image&per_page=3&_fields=id',{headers:{'X-WP-Nonce':c.boot.nonce}})).json();
const {id}=await core('/layouts','POST',{title:'Página inicial QA',kind:'section'});
const n=(i,type,props={},children=[])=>({id:i,type,props,children});
await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root:n('root','container',{},[n('hero','container',{label:'Hero'},[n('h','heading',{text:'Seu estilo, sem esforço.'}),n('b','button',{text:'Ver produtos',href:'/loja/'})]),
 n('cols','columns',{cols:2},[n('c1','container',{},[n('l','list',{items:'Troca fácil\nPix com desconto',marker:'check'})]),n('c2','container',{},[n('d','divider'),n('v','video',{href:'https://youtu.be/dQw4w9WgXcQ',title:'Coleção'})])]),
 n('g','gallery',{images:media.map(m=>m.id).join(','),cols:3})])}});
const br=await chromium.launch(),cookies=[...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path}));
let fail=0;const errors=[];const t=async(name,fn)=>{try{await fn();console.log('OK',name)}catch(e){fail++;console.log('FAIL',name,e.message.slice(0,400))}};
const open=async(w,h,theme,touch)=>{const x=await br.newContext({locale:'pt-BR',viewport:{width:w,height:h},hasTouch:!!touch,isMobile:!!touch});await x.addCookies(cookies);await x.addInitScript(th=>{try{localStorage.setItem('archpanel-theme',th)}catch(e){}},theme);const p=await x.newPage();p.on('pageerror',e=>errors.push(e.message));
 await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForFunction(()=>window.__archcore?.cur);await p.frameLocator('#cv').locator('.ac-columns').waitFor();await p.locator('#acs-splash').waitFor({state:'detached'});await p.waitForTimeout(500);return [x,p]};
const geometry=p=>p.evaluate(()=>{const vis=[...document.querySelectorAll('.bar button,.bar a,.tools button,.mviews button')].filter(e=>e.getClientRects().length);const R=vis.map(e=>({e,r:e.getBoundingClientRect(),n:e.getAttribute('aria-label')||e.textContent}));const out=[];
 for(const a of R){if(a.r.right>innerWidth+.5||a.r.left<-.5)out.push('fora '+a.n);if(a.r.height<43.5||a.r.width<43.5)out.push('alvo '+a.n+' '+Math.round(a.r.width)+'x'+Math.round(a.r.height));if(a.r.height>60)out.push('quebrado '+a.n);
  for(const b of R)if(a!==b&&a.n<b.n&&a.r.left<b.r.right-1&&b.r.left<a.r.right-1&&a.r.top<b.r.bottom-1&&b.r.top<a.r.bottom-1)out.push('sobrepõe '+a.n+' / '+b.n)}
 if(document.documentElement.scrollWidth>innerWidth)out.push('rolagem horizontal');return out});
try{
for(const [w,h,touch] of [[320,640,1],[375,812,1],[390,844,1],[414,896,1],[430,932,1],[768,1024,1],[1024,768,1],[900,700,0],[1180,800,0],[1366,768,0],[1920,1080,0]])for(const theme of ['light','dark']){
 await t(`${w}px ${theme}: barra íntegra`,async()=>{const [x,p]=await open(w,h,theme,touch);try{
  assert.deepEqual(await geometry(p),[]);await p.screenshot({path:`${OUT}/${w}-${theme}.png`});
  if(w<1024){const nav=p.getByRole('navigation',{name:'Áreas do editor'});assert.equal(await nav.locator('button').count(),4);
   // Desktop escolhido na prévia não devolve a barra de computador ao celular.
   await p.getByRole('button',{name:/^Dispositivo:/}).click();await p.getByRole('menuitem',{name:'Computador'}).click();await p.waitForTimeout(300);assert.deepEqual(await geometry(p),[]);
   if(w===390){await nav.getByRole('button',{name:'Inserir'}).click();await p.screenshot({path:`${OUT}/390-${theme}-inserir.png`});await nav.getByRole('button',{name:'Camadas'}).click();await p.screenshot({path:`${OUT}/390-${theme}-camadas.png`});await p.locator('.tree .row').nth(1).click();await nav.getByRole('button',{name:'Editar'}).click();await p.screenshot({path:`${OUT}/390-${theme}-editar.png`})}}
 }finally{await x.close()}})}
const [x,p]=await open(1920,1080,'dark');const f=p.frameLocator('#cv');
await t('Widgets novos renderizam no canvas',async()=>{for(const s of ['.ac-columns','.ac-list li','.ac-divider','.ac-video iframe'])assert(await f.locator(s).count()>0,s);if(media.length)assert(await f.locator('.ac-gallery img').count()>0)});
await t('Biblioteca: sinônimo, sem resultados e limpar',async()=>{const q=p.getByRole('searchbox',{name:'Buscar elemento'});await q.fill('youtube');assert.equal(await p.locator('.lib .tile').count(),1);await q.fill('zzzz');await p.getByText('Nenhum elemento corresponde').waitFor();await p.getByRole('button',{name:'Limpar busca'}).click();assert(await p.locator('.lib .tile').count()>8)});
await t('Colunas inserida já nasce com dois blocos',async()=>{await p.locator('.lib .tile>button').filter({hasText:/^Colunas$/}).click();await p.waitForTimeout(600);const last=await p.evaluate(()=>{let r;(function w(n){if(n.type==='columns')r=n;(n.children||[]).forEach(w)})(window.__archcore.doc.root);return r.children.map(c=>c.type)});assert.deepEqual(last,['container','container']);await p.getByRole('button',{name:'Desfazer',exact:true}).click()});
await t('Renomear e bloquear persistem e impedem excluir',async()=>{await p.locator('.left .tabs button').filter({hasText:/^Camadas$/}).click();const row=p.locator('.tree .row').nth(1);p.once('dialog',d=>d.accept('Destaque principal'));await row.click({button:'right'});await p.getByRole('menuitem',{name:'Renomear'}).click();await p.locator('.tree .row').nth(1).click({button:'right'});await p.getByRole('menuitem',{name:'Bloquear'}).click();
 await p.waitForFunction(()=>!window.__archcore.dirty&&!window.__archcore.inflight,null,{timeout:15000});const j=await core('/layouts/'+id);assert.deepEqual(j.draft.root.children[0].meta,{name:'Destaque principal',locked:true});await p.locator('.tree .row').nth(1).click();await p.keyboard.press('Delete');assert.equal(await p.evaluate(()=>window.__archcore.doc.root.children[0].id),'hero');
 await p.screenshot({path:`${OUT}/1920-dark-inspetor.png`})});
await t('Prévia isolada abre e fecha sem publicar',async()=>{await p.getByRole('button',{name:'Prévia',exact:true}).click();await p.frameLocator('dialog.pv iframe').getByText('Seu estilo, sem esforço.').waitFor();await p.screenshot({path:`${OUT}/1920-dark-previa.png`});await p.getByRole('button',{name:'Voltar ao editor'}).click();assert(!(await core('/layouts/'+id)).live)});
await t('Confirmação de publicação mostra escopo e permite voltar',async()=>{await p.getByRole('button',{name:'Publicar',exact:true}).click();await p.getByRole('dialog',{name:'Publicar alterações'}).waitFor();await p.screenshot({path:`${OUT}/1920-dark-publicar.png`});await p.getByRole('button',{name:'Voltar ao editor'}).click();assert(!(await core('/layouts/'+id)).live)});
await t('Entrada visível e Modelos acessíveis em todas as larguras',async()=>{for(const w of [390,768,1180,1366]){const y=await br.newContext({viewport:{width:w,height:800}});await y.addCookies(cookies);const q=await y.newPage();await q.goto(URL_+'/dashboard/estudio/layout');await q.getByRole('heading',{name:'O que você quer editar?'}).waitFor();await q.locator('#acs-splash').waitFor({state:'detached'});await q.getByRole('button',{name:'Modelos',exact:true}).click();await q.getByRole('button',{name:'Voltar aos documentos'}).click();await q.getByRole('heading',{name:'O que você quer editar?'}).waitFor();await y.close()}});
await t('Entrada do Studio: busca de documento',async()=>{await p.goto(URL_+'/dashboard/estudio/layout');await p.getByRole('searchbox',{name:'Buscar documento'}).fill('Página inicial QA');await p.locator('.start .cards button').first().waitFor();await p.screenshot({path:`${OUT}/1920-dark-entrada.png`})});
await x.close();
await t('Sem erros JavaScript',async()=>assert.deepEqual(errors,[]));
}finally{await br.close();await core('/layouts/'+id+'/trash','POST',{}).catch(()=>{})}
process.exitCode=fail?1:0})().catch(e=>{console.error('FAIL',e.message.slice(0,500));process.exit(1)});
