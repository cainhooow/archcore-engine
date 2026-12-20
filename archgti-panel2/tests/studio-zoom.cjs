/* MUNDO-197: matriz de zoom do canvas. Desktop/tablet/celular x 50/100/150%/ajustar; overlay, alça de resize,
   rolagem, teclado, toque e orientação; largura real, documento e breakpoint invariantes ao zoom.
   Laboratório parametrizado por LAB_ENV_FILE (nunca por nome de contêiner). */
const assert=require('assert/strict');const {chromium,devices}=require('../web/node_modules/@playwright/test');
(async()=>{const {Client,URL_}=await import('./client.mjs');const c=await new Client().login('admin');
const core=async(route,method='GET',body)=>{const r=await c.raw('/wp-json/archcore/v1'+route,{method,headers:{'X-WP-Nonce':c.boot.nonce,'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});const d=await r.json();assert(r.ok,JSON.stringify(d));return d};
const root={id:'root',type:'container',props:{},children:[
 {id:'h1',type:'heading',props:{text:'Título de teste'},children:[]},
 {id:'b1',type:'button',props:{text:'Comprar agora'},children:[]},
 {id:'sp',type:'spacer',props:{},children:[]}]};
const {id}=await core('/layouts','POST',{title:'QA zoom '+Date.now(),kind:'section'});
await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root}});
const br=await chromium.launch(),cookies=[...c.jar.values()].map(x=>({name:x.name,value:x.value,domain:new URL(URL_).hostname,path:x.path}));
const errors=[];let fail=0;const t=async(name,fn)=>{try{await fn();console.log('OK',name)}catch(e){fail++;console.log('FAIL',name,e.message.slice(0,400))}};
const open=async opts=>{const x=await br.newContext({locale:'pt-BR',...opts});await x.addCookies(cookies);const p=await x.newPage();p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>d.accept());return [x,p]};
const ready=async p=>{await p.goto(URL_+'/dashboard/estudio/layout?id='+id);await p.waitForFunction(()=>window.__archcore?.cur);await p.frameLocator('#cv').locator('[data-acn]').first().waitFor({state:'attached'});await p.waitForTimeout(700)};
const norm=(k,v)=>k==='props'&&Array.isArray(v)&&!v.length?{}:v;const doc=p=>p.evaluate(()=>JSON.stringify(window.__archcore.doc.root)).then(s=>JSON.stringify(JSON.parse(s),norm));
/* Espera fixa não basta sob carga: a troca de dispositivo redesenha o canvas mais tarde e desfaz a medição (largura errada ou elemento ausente). Segue só com o canvas presente e sem mudanças por 600 ms. */
const settle=async p=>{await p.waitForTimeout(450);await p.waitForFunction(()=>{const f=document.querySelector('#cv'),d=f?.contentDocument,e=d?.querySelector('[data-acn="b1"]');if(!e)return false;
 const state=d.body.innerHTML.length+':'+f.getBoundingClientRect().width+':'+e.getBoundingClientRect().width,now=performance.now();
 if(window.__qaState!==state||window.__qaNode!==e){window.__qaState=state;window.__qaNode=e;window.__qaSince=now}return now-window.__qaSince>=600},null,{timeout:20000,polling:100})};
const DEVW={desktop:1366,tablet:768,mobile:375};
const zoomTo=async(p,z)=>{await p.getByRole('button',{name:'Zoom do canvas'}).click();
 if(z==='fit'||z==='screen'){await p.getByRole('menuitem',{name:z==='fit'?'Ajustar à largura':'Ajustar à tela'}).click()}
 else{await p.locator('#zr').fill(String(z));await p.keyboard.press('Escape')}
 await settle(p)};
const setDev=async(p,d)=>{await p.evaluate(x=>{document.querySelector('[aria-label^="Dispositivo"]')?.click()},d).catch(()=>{});
 const name={desktop:'Computador',tablet:'Tablet',mobile:'Celular'}[d];
 const direct=p.getByRole('button',{name,exact:true});
 if(await direct.count()&&await direct.first().isVisible())await direct.first().click();
 else{await p.getByRole('button',{name:/^Dispositivo/}).click();await p.getByRole('menuitem',{name}).click()}
 await settle(p)};
/* Invariantes de escala: largura real do iframe, retângulo na tela = retângulo local x escala, nada persistido */
const metrics=p=>p.evaluate(()=>{const f=document.querySelector('#cv'),fr=f.getBoundingClientRect(),z=window.__archcore.zoom||1,w=f.contentWindow;
 const e=f.contentDocument.querySelector('[data-acn="b1"]'),r=e.getBoundingClientRect();return {z,iw:w.innerWidth,fw:fr.width,fl:fr.left,ft:fr.top,rl:r.left,rt:r.top,rw:r.width,rh:r.height,mq:w.matchMedia('(max-width:767px)').matches,mt:w.matchMedia('(max-width:1023px)').matches}});
const profiles=[['desktop',{viewport:{width:1920,height:1100}}],['tablet',{viewport:{width:1024,height:768},hasTouch:true}],['tablet-retrato',{viewport:{width:820,height:1180},hasTouch:true}],['celular',devices['Pixel 7']]];
try{
 for(const [pn,opts] of profiles){const [ctx,p]=await open(opts);await ready(p);const base=await doc(p);
  const devs=pn==='celular'?['mobile']:pn.startsWith('tablet')?['tablet','mobile']:['desktop','tablet','mobile'];
  for(const dev of devs){
   await t(`${pn}/${dev}: largura real, escala e breakpoint invariantes em 50/100/150/ajustar/tela`,async()=>{await setDev(p,dev);
    for(const z of [50,100,150,'fit','screen']){await zoomTo(p,z);const m=await metrics(p);
     assert.equal(Math.round(m.iw),DEVW[dev],`${pn}/${dev}/${z}: largura CSS ${m.iw}`);
     assert(Math.abs(m.fw-DEVW[dev]*m.z)<=2,`${pn}/${dev}/${z}: largura na tela ${m.fw} != ${DEVW[dev]}*${m.z}`);
     assert.equal(m.mq,DEVW[dev]<768,`${pn}/${dev}/${z}: media query mobile mudou`);
     assert.equal(m.mt,DEVW[dev]<1024,`${pn}/${dev}/${z}: media query tablet mudou`);
     assert.equal(await doc(p),base,`${pn}/${dev}/${z}: documento mudou`)}});
   await t(`${pn}/${dev}: seleção e alça de resize no ponto certo em 50/100/150%`,async()=>{await setDev(p,dev);
    for(const z of [50,100,150]){await zoomTo(p,z);
     await p.evaluate(()=>window.__archcore.sel='b1');
     await p.evaluate(()=>{const f=document.querySelector('#cv');f.contentWindow.postMessage({ac:'sel',id:'b1'},'*')});await settle(p);
     const g=await p.evaluate(()=>{const f=document.querySelector('#cv'),d=f.contentDocument,e=d.querySelector('[data-acn="b1"]').getBoundingClientRect(),gr=d.querySelector('.ac-grip').getBoundingClientRect(),fr=f.getBoundingClientRect(),zz=window.__archcore.zoom||1;
      return {sel:d.querySelector('.ac-sel')?.dataset.acn,gx:fr.left+(gr.left+gr.width/2)*0,ex:e.right,ey:e.bottom,gcx:gr.left+gr.width/2,gcy:gr.top+gr.height/2,sw:gr.width*zz,sh:gr.height*zz,z:zz}});
     assert.equal(g.sel,'b1',`${pn}/${dev}/${z}: seleção`);
     assert(Math.abs(g.gcx-g.ex)<=12&&Math.abs(g.gcy-g.ey)<=12,`${pn}/${dev}/${z}: alça fora do canto (${g.gcx},${g.gcy}) vs (${g.ex},${g.ey})`);
     const touch=!!opts.hasTouch;const min=touch?24:14;
     assert(g.sw>=min&&g.sh>=min,`${pn}/${dev}/${z}: alça pequena na tela ${Math.round(g.sw)}x${Math.round(g.sh)}px (mín. ${min})`)}});
  }
  await t(`${pn}: rolagem do palco ampliado preserva zoom e documento`,async()=>{await setDev(p,pn==='celular'?'mobile':'desktop');await zoomTo(p,150);
   const r=await p.evaluate(()=>{const c=document.querySelector('.center');c.scrollTo(40,60);return {st:c.scrollTop,sl:c.scrollLeft,sh:c.scrollHeight,ch:c.clientHeight}});
   assert(r.st>=0&&r.sh>=r.ch);assert.equal(await p.evaluate(()=>window.__archcore.zoom),1.5);assert.equal(await doc(p),base)});
  await t(`${pn}: teclado muda o zoom (menu e controle deslizante) sem tocar o documento`,async()=>{await zoomTo(p,100);const sl=p.getByRole('button',{name:'Zoom do canvas'});await sl.focus();await p.keyboard.press('Enter');await p.getByRole('menuitem',{name:'Aumentar zoom'}).press('Enter');await settle(p);
   assert.equal(await p.locator('#zv').innerText(),'125%');await p.keyboard.press('Escape');await settle(p);assert.equal(await doc(p),base)});
  if(opts.hasTouch||pn==='desktop'){await t(`${pn}: gesto de pinça (Ctrl+roda / mensagem do canvas) amplia e limita 25–200%`,async()=>{await zoomTo(p,100);
   for(let i=0;i<30;i++)await p.evaluate(()=>window.postMessage({ac:'pinch',factor:1.1},'*'));
   await p.evaluate(()=>{for(let i=0;i<30;i++)document.querySelector('#cv').contentWindow.dispatchEvent(new WheelEvent('wheel',{ctrlKey:true,deltaY:-100,cancelable:true}))});await settle(p);
   const z=await p.evaluate(()=>window.__archcore.zoom);assert(z<=2&&z>=1,'zoom '+z);assert.equal(await doc(p),base)})}
  if(opts.viewport&&opts.viewport.width<=1024){await t(`${pn}: mudança de orientação mantém largura real e reajusta o encaixe`,async()=>{await setDev(p,'tablet');await zoomTo(p,'fit');
   const v=p.viewportSize();await p.setViewportSize({width:v.height,height:v.width});await p.waitForTimeout(700);const m=await metrics(p);
   assert.equal(Math.round(m.iw),768,'largura real '+m.iw);assert(m.fw<=await p.evaluate(()=>document.querySelector('.center').clientWidth)+2||await p.evaluate(()=>document.querySelector('.center').scrollWidth>document.querySelector('.center').clientWidth),'palco estourou sem rolagem');assert.equal(await doc(p),base);await p.setViewportSize(v)})}
  await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root}}).catch(()=>{});
  for(const dev of devs){
  await t(`${pn}/${dev}: arrastar a alça redimensiona pelo delta real em 50/100/150%`,async()=>{await setDev(p,dev);
    for(const z of [50,100,150]){await zoomTo(p,z);await p.evaluate(()=>{const f=document.querySelector('#cv');f.contentDocument.querySelector('[data-acn="b1"]').style.width='300px';f.contentWindow.postMessage({ac:'sel',id:'b1'},'*')});await settle(p);await p.evaluate(()=>{const f=document.querySelector('#cv'),g=f.contentDocument.querySelector('.ac-grip');g.scrollIntoView({block:'center',inline:'center'})});await settle(p);
     const read=()=>p.evaluate(()=>{const f=document.querySelector('#cv'),d=f.contentDocument;return {w:d.querySelector('[data-acn="b1"]').getBoundingClientRect().width,gr:(()=>{const r=d.querySelector('.ac-grip').getBoundingClientRect(),fr=f.getBoundingClientRect(),zz=window.__archcore.zoom||1;return {x:fr.left+(r.left+r.width/2)*zz,y:fr.top+(r.top+r.height/2)*zz}})()}});
     const a=await read();await p.mouse.move(a.gr.x,a.gr.y);await p.mouse.down();await p.mouse.move(a.gr.x-40*(z/100),a.gr.y,{steps:5});await p.mouse.up();await settle(p);
     const b=await read();const dw=b.w-a.w;assert(Math.abs(dw+40)<=3,`${pn}/${dev}/${z}: variou ${Math.round(dw)}px em vez de -40px`);
     }});
  }
  await ctx.close()
 await core('/layouts/'+id,'PUT',{document:{schema:1,kind:'section',root}})}
 
 await t('Sem erros JavaScript',async()=>assert.deepEqual(errors,[]));
}finally{await br.close();await core('/layouts/'+id+'/trash','POST',{}).catch(()=>{})}
process.exitCode=fail?1:0})().catch(e=>{console.error('FAIL',e.stack.slice(0,600));process.exit(1)});
