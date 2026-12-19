// Reorganiza a apresentação sem criar, remover ou renomear campos: os mesmos elementos mudam de lugar.
(()=>{'use strict';
const app=document.getElementById('ap-app');if(!app)return;const route=app.dataset.apRoute;
const el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};

// Listas: busca e botão à vista; demais filtros em "Mais filtros" (aberto quando algum está em uso).
app.querySelectorAll('form.ap-filter-bar').forEach(form=>{
 const labels=[...form.children].filter(n=>n.tagName==='LABEL');if(labels.length<3)return;
 const submit=form.querySelector(':scope>button[type=submit],:scope>button:not([type])');
 const more=el('details','ap-more-filters'),grid=el('div','ap-more-grid');more.append(el('summary','', 'Mais filtros'),grid);
 labels.slice(1).forEach(label=>grid.append(label));if(submit)labels[0].after(submit);form.append(more);
 const used=()=>[...grid.querySelectorAll('input,select')].some(f=>f.type==='checkbox'?f.checked:!['','any'].includes(f.value));
 more.open=used();
});

// Cadastros longos: índice lateral das seções e explicação do que acontece ao salvar.
const forms={'order-new':'O pedido é criado como pendente. Nenhuma cobrança é feita.','customer':'As alterações valem para as próximas compras. Pedidos antigos não mudam.','customer-new':'A conta é criada para o cliente comprar na loja.','coupon':'O cupom passa a valer na loja conforme a validade e as regras escolhidas.','coupon-new':'O cupom passa a valer na loja conforme a validade e as regras escolhidas.','opportunity':'Revise o conteúdo e o público antes de ativar a campanha.','business-info':'Estas informações aparecem na loja. Revise a prévia antes de salvar.','consent':'Define o aviso de cookies que os visitantes veem.','preferences':'Vale somente para a sua conta.'};
if(forms[route]){
 const rail=el('aside','ap-rail'),list=el('nav','ap-rail-nav');rail.setAttribute('aria-label','Nesta tela');
 rail.append(el('h2','','Nesta tela'),list,el('p','ap-rail-help',forms[route]));
 let signature='';
 const build=()=>{
  const targets=[...app.querySelectorAll('section.ap-card>h2,details.ap-card>summary,section.ap-card>header h2,form>h2,form h3,.ap-card>form>h2')].filter(n=>n.offsetParent&&!n.closest('.ap-rail,dialog')&&!/^#\d/.test(n.textContent.trim()));
  const next=targets.map(n=>n.textContent).join('|');if(next===signature)return;signature=next;list.replaceChildren();
  targets.forEach(node=>{const link=el('button','ap-rail-link',node.textContent.trim());link.type='button';link.addEventListener('click',()=>{const box=node.closest('details');if(box)box.open=true;node.scrollIntoView({block:'start'});const field=(box||node.parentElement).querySelector('input,select,textarea');field?.focus({preventScroll:true});});list.append(link);});
  list.hidden=targets.length<2;
 };
 app.classList.add('ap-with-rail');app.append(rail);build();
 let timer;new MutationObserver(records=>{if(records.every(r=>rail.contains(r.target)))return;clearTimeout(timer);timer=setTimeout(build,200);}).observe(app,{childList:true,subtree:true});
}

// Marketing: seções agrupadas pelo objetivo e resumo em indicadores.
if(route==='marketing'){
 const tabs=app.querySelector('.agme-tabs');
 if(tabs){
  const view=new URLSearchParams(location.search).get('view')||'';
  const groups=[['Resumo',['']],['Mensagens',['campaigns','automations','templates']],['Público',['contacts','segments']],['Envio e entrega',['queue','health','settings','sending','test']]];
  const links=[...tabs.querySelectorAll('a')].map(a=>({a,view:new URL(a.href).searchParams.get('view')||''}));
  const used=new Set(),wrap=el('div','ap-subnav');
  groups.forEach(([name,views],index)=>{const items=views.flatMap(v=>links.filter(l=>l.view===v));if(index===groups.length-1)items.push(...links.filter(l=>!used.has(l)&&!items.includes(l)&&!groups.some(g=>g[1].includes(l.view))));if(!items.length)return;const box=el('div','ap-subnav-group');box.append(el('span','ap-subnav-title',name));items.forEach(l=>{used.add(l);if(l.view===view)l.a.setAttribute('aria-current','page');box.append(l.a);});wrap.append(box);});
  tabs.replaceChildren(wrap);tabs.classList.add('ap-grouped');
 }
 if(!new URLSearchParams(location.search).get('view'))statTiles(app.querySelector('section.ap-card>ul'));
}
function statTiles(list){
 if(!list)return;const items=[...list.children].map(li=>li.textContent.match(/^([^:]+):\s*(.+)$/));if(!items.length||items.some(m=>!m))return;
 const grid=el('div','ap-stats');items.forEach(([,label,value])=>{const tile=el('div','ap-stat');tile.append(el('span','',label),el('strong','',value));grid.append(tile);});list.replaceWith(grid);
}
// Favoritos: duas visões em abas, sem rolar uma tabela para chegar à outra.
if(route==='native-wishlist'){
 const heading=[...app.querySelectorAll('header.ap-section-heading')].pop(),cards=[...app.querySelectorAll(':scope>section.ap-card')];
 if(heading&&cards.length>1){const panels=[['Produtos mais salvos',[cards[cards.length-2]]],['Listas dos clientes',[heading,cards[cards.length-1]]]];const bar=el('div','ap-views');bar.setAttribute('role','group');bar.setAttribute('aria-label','Visões');const show=index=>panels.forEach(([,nodes],i)=>{nodes.forEach(n=>n.hidden=i!==index);bar.children[i].setAttribute('aria-pressed',String(i===index));});panels.forEach(([name],i)=>{const b=el('button','',name);b.type='button';b.addEventListener('click',()=>show(i));bar.append(b);});panels[0][1][0].before(bar);show(new URLSearchParams(location.search).has('agw_page')?1:0);}
}
// WhatsApp: prévia do botão de conversa enquanto o lojista digita (nada é salvo aqui).
if(route==='whatsapp-chat'){
 const form=app.querySelector('form'),fields=form?[...form.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=submit]),textarea')]:[];
 if(fields.length===3){const [number,name,message]=fields,preview=el('aside','ap-chat-preview'),title=el('strong'),bubble=el('p'),to=el('small');preview.append(el('h2','','Prévia'),title,bubble,to);const paint=()=>{title.textContent=name.value||'Nome não informado';bubble.textContent=message.value||'Sem saudação';to.textContent=number.value?'Conversa com o número '+number.value.replace(/\D/g,''):'Número não informado';};fields.forEach(f=>f.addEventListener('input',paint));paint();const wrap=el('div','ap-split');form.before(wrap);wrap.append(form,preview);}
}
// Ofertas e avisos: lista vazia explica para que serve e leva à ação.
if(route==='opportunities'){
 const empty=[...app.querySelectorAll('.ap-card')].find(c=>c.textContent.trim()==='Nenhuma campanha cadastrada.'),create=[...app.querySelectorAll('a')].find(a=>a.textContent.trim()==='Nova campanha');
 if(empty&&create){const action=create.cloneNode(true);empty.classList.add('ap-empty');empty.append(el('p','','Use campanhas para destacar um cupom, um lançamento ou um aviso na loja. Você revisa tudo antes de ativar.'),action);}
}
if(route==='native-reviews')statTiles([...app.querySelectorAll('section.ap-card>ul')][0]);
})();
