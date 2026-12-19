/* Shared native-form workspaces. Field names, nonces and save handlers stay authoritative. */
(() => {
'use strict';
const cfg=window.ArchPanelWorkspace;
if(!cfg||!window.jQuery)return;
const $=window.jQuery,q=(s,r=document)=>r.querySelector(s),all=(s,r=document)=>[...r.querySelectorAll(s)];
function node(tag,props={},...children){const n=document.createElement(tag);for(const[k,v]of Object.entries(props)){if(k==='class')n.className=v;else if(k==='text')n.textContent=v;else n.setAttribute(k,v);}for(const c of children)n.append(c);return n;}
function button(label,handler,secondary=true){const n=node('button',{type:'button',class:'ap-button'+(secondary?' ap-secondary':''),text:label});n.addEventListener('click',handler);return n;}
function heading(title,description,back){const wrap=q('#wpbody-content>.wrap')||q('#wpbody-content .wrap');if(!wrap)return null;const original=q(':scope>h1',wrap),head=node('header',{class:'ap-workspace-heading'}),copy=node('div',{class:'ap-workspace-heading-copy'});if(back)copy.append(node('a',{href:back.url,class:'ap-workspace-back',text:back.label}));if(original){original.textContent=title||original.textContent;copy.append(original);}else copy.append(node('h1',{text:title}));if(description)copy.append(node('p',{text:description}));const actions=node('div',{class:'ap-workspace-actions'});head.append(copy,actions);wrap.prepend(head);return{head,actions,wrap};}
if(['content','fields'].includes(cfg.kind))window.ArchPanelWorkspaceControls={node,q,all,button,heading};
function terms(){
 const wrap=q('#wpbody-content>.wrap');
 if(!wrap)return;
 const title=q(':scope>h1',wrap)?.textContent||'Organização';
 const header=heading(title,null,cfg.termsBack?.url?cfg.termsBack:{url:cfg.settings,label:'← Configurações'});
 const columns=q('#col-container',wrap);
 const addPanel=columns&&q('#col-left',columns);
 const listPanel=columns&&q('#col-right',columns);
 const nativeForm=addPanel&&q('#addtag',addPanel);
 const search=q(':scope > form.search-form',wrap);
 const searchSummary=q(':scope > .subtitle',wrap);
 const attributeTerms=cfg.termsBack?.url===cfg.attributesUrl;
 if(attributeTerms&&search){
  const input=q('input[type=search]',search);
  const submit=q('input[type=submit]',search);
  if(input)input.placeholder='Buscar termos';
  if(submit)submit.value='Buscar';
 }
 if(nativeForm&&listPanel){
  const openLabel=attributeTerms?'Novo termo':q('.form-wrap > h2',addPanel)?.textContent.trim()||'Adicionar novo';
  const toggle=button(openLabel,()=>setCreating(addPanel.hidden),false);
  toggle.setAttribute('aria-controls',addPanel.id);
  function setCreating(creating,moveFocus=true){
   addPanel.hidden=!creating;
   listPanel.hidden=creating;
   if(search)search.hidden=creating;
   if(searchSummary)searchSummary.hidden=creating;
   columns.dataset.apTermView=creating?'create':'list';
   toggle.textContent=creating?'Voltar à lista':openLabel;
   toggle.setAttribute('aria-expanded',String(creating));
   if(!moveFocus)return;
   if(creating)q('#tag-name',nativeForm)?.focus();
   else toggle.focus();
  }
  header.actions.append(toggle);
  setCreating(false,false);
 }
 if(cfg.sortableAttribute)termOrder(listPanel);
 document.body.classList.add('ap-workspace-ready');
}
function termOrder(panel){
 const params=window.woocommerce_term_ordering_params;
 const list=panel&&q('#the-list',panel);
 if(!params||!list)return;
 const status=node('p',{class:'ap-workspace-result',role:'status'});
 list.closest('table').before(status);
 let saving=false;
 const rows=()=>all(':scope > tr[id^="tag-"]',list);
 function refresh(){
  const terms=rows();
  terms.forEach((row,index)=>{
   const cell=q('.column-name',row);
   if(!cell||!q('a.row-title',cell))return;
   let actions=q('.ap-term-order',cell);
   if(!actions){
    const name=q('a.row-title',cell).textContent.trim();
    const up=button('↑',()=>move(row,-1));
    const down=button('↓',()=>move(row,1));
    up.setAttribute('aria-label',`Subir ${name}`);
    down.setAttribute('aria-label',`Descer ${name}`);
    actions=node('div',{class:'ap-term-order'},up,down);
    cell.append(actions);
   }
   actions.firstElementChild.setAttribute('aria-disabled',String(saving||index===0));
   actions.lastElementChild.setAttribute('aria-disabled',String(saving||index===terms.length-1));
  });
 }
 async function move(row,step){
  const terms=rows();
  const neighbor=terms[terms.indexOf(row)+step];
  if(!neighbor||saving)return;
  const [upper,lower]=step<0?[neighbor,row]:[row,neighbor];
  const sortable=$(list);
  const drag=typeof sortable.sortable==='function'&&sortable.sortable('instance');
  if(drag?.dragging||list.querySelector('.ui-sortable-helper'))return;
  const dragEnabled=drag&&!sortable.sortable('option','disabled');
  if(dragEnabled)sortable.sortable('disable');
  saving=true;
  refresh();
  status.textContent='Salvando a ordem…';
  try{
   const result=await $.post(window.ajaxurl,{action:'woocommerce_term_ordering',security:params.nonce,
    id:lower.id.slice(4),nextid:upper.id.slice(4),thetaxonomy:params.taxonomy});
   if(!['','0','children'].includes(String(result).trim()))throw new Error();
   const focused=document.activeElement;
   upper.before(lower);
   if(lower.contains(focused))focused.focus({preventScroll:true});
   status.textContent='Ordem salva.';
  }catch{
   status.textContent='Falha ao salvar a ordem. Tente novamente.';
  }finally{
   saving=false;
   if(dragEnabled)sortable.sortable('enable');
   refresh();
  }
 }
 $(list).on('sortstop',refresh);
 $(document).ajaxComplete((event,xhr,options)=>{
  if(typeof options.data==='string'&&/(?:^|&)action=(?:add-tag|delete-tag)(?:&|$)/.test(options.data))refresh();
 });
 refresh();
}
function attributes(){
 const wrap=q('#wpbody-content>.wrap.woocommerce');
 if(!wrap)return;
 const table=q('.attributes-table',wrap);
 const header=heading(table?'Atributos globais':'Editar atributo',null,table
  ?{url:cfg.products,label:'← Produtos'}:{url:cfg.attributesUrl,label:'← Atributos globais'});
 const form=q('form:has([name="attribute_label"])',wrap);
 if(form){
  form.classList.add('ap-attribute-form');
  q('p.submit',form)?.classList.add('ap-form-actions');
  q('button[type="submit"]',form)?.classList.add('ap-button');
 }
 if(table&&form){
  const list=q('#col-right',wrap),create=q('#col-left',wrap);
  const toolbar=attributeList(table);
  const toggle=button('Novo atributo',()=>switchView(create.hidden),false);
  toggle.setAttribute('aria-controls',create.id);
  header.actions.append(toggle);
  function switchView(creating,focus=true){
   create.hidden=!creating;
   list.hidden=creating;
   if(toolbar)toolbar.hidden=creating;
   toggle.textContent=creating?'Voltar à lista':'Novo atributo';
   toggle.setAttribute('aria-expanded',String(creating));
   if(focus)(creating?q('#attribute_label',form):toggle)?.focus();
  }
  switchView(Boolean(q('#woocommerce_errors',wrap)),false);
 }
 document.body.classList.add('ap-workspace-ready');
}
function attributeList(table){
 const rows=all('tbody tr',table).filter(row=>q('.configure-terms',row));
 if(!rows.length){
  if(q('tbody > tr:only-child > td[colspan]',table)){
   table.hidden=true;
   table.after(node('p',{class:'ap-empty ap-attributes-empty',text:'Nenhum atributo global cadastrado.'}));
  }
  return null;
 }
 table.classList.add('ap-data-table','ap-responsive-table');
 table.setAttribute('role','table');
 const headers=all('thead th',table).map(cell=>cell.textContent.trim());
 const fold=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase('pt-BR').trim();
 const records=rows.map(row=>{
  row.setAttribute('role','row');
  const cells=[...row.cells];
  cells.forEach((cell,index)=>{
   cell.setAttribute('role','cell');
   cell.dataset.label=headers[index];
  });
  const terms=q('.configure-terms',row);
  const title=q('strong a',row);
  const actions=q('.row-actions',row);
  const name=title?.textContent.trim()||'';
  if(actions){
   const summary=node('summary',{'aria-label':`Ações para ${name}`,text:'Ações'});
   actions.classList.replace('row-actions','ap-attribute-row-actions');
   cells[0].append(node('details',{class:'ap-attribute-actions'},summary,actions));
  }
  terms.classList.add('ap-attribute-terms-link');
  return {row,key:fold(`${name} ${cells[1].textContent}`)};
 });
 const input=node('input',{type:'search',placeholder:'Nome ou slug'});
 const count=node('span',{class:'ap-workspace-result',role:'status'});
 const toolbar=node('div',{class:'ap-workspace-search'},node('label',{},node('span',{text:'Buscar atributos'}),input),count);
 table.closest('#col-container').before(toolbar);
 const empty=node('p',{class:'ap-empty',text:'Nenhum atributo corresponde à busca.'});
 const indicator=node('span');
 const prev=button('Anterior',()=>show(page-1));
 const next=button('Próxima',()=>show(page+1));
 const pagination=node('nav',{class:'ap-pagination','aria-label':'Paginação de atributos'},prev,indicator,next);
 table.after(empty,pagination);
 const pageSize=20;
 let page=1;
 function show(requested){
  const search=fold(input.value);
  const matches=records.filter(record=>record.key.includes(search));
  const pages=Math.max(1,Math.ceil(matches.length/pageSize));
  page=Math.min(pages,Math.max(1,requested));
  const visible=new Set(matches.slice((page-1)*pageSize,page*pageSize));
  for(const record of records)record.row.hidden=!visible.has(record);
  table.hidden=!matches.length;
  empty.hidden=Boolean(matches.length);
  pagination.hidden=pages===1;
  prev.disabled=page===1;
  next.disabled=page===pages;
  indicator.textContent=`Página ${page} de ${pages}`;
  count.textContent=`${matches.length} ${matches.length===1?'atributo':'atributos'}${pages>1?` · ${indicator.textContent}`:''}`;
 }
 input.addEventListener('input',()=>show(1));
 show(1);
 return toolbar;
}
function order(){
 const form=q('form#order, form#post');
 const body=form&&q('#post-body',form);
 if(!body||!q('#woocommerce-order-data',body))return;
 const creating=new URL(location.href).searchParams.get('action')==='new'||location.pathname.endsWith('/post-new.php');
 const header=heading(creating?'Novo pedido':'Editar pedido',null,{url:cfg.orders,label:'← Pedidos'});
 if(!header)return;
 const groups=new Map([
  ['details',{label:'Dados e endereços',boxes:[]}],
  ['items',{label:'Itens e totais',boxes:[]}],
  ['notes',{label:'Notas',boxes:[]}],
  ['actions',{label:'Ações e pagamento',boxes:[]}],
  ['integrations',{label:'Integrações',boxes:[]}]
 ]);
 const sectionByBox={
  'woocommerce-order-data':'details',
  'woocommerce-order-items':'items',
  'woocommerce-order-notes':'notes',
  'woocommerce-order-actions':'actions',
  'archpanel-financial-attestation':'actions'
 };
 const boxes=all('.postbox-container > .meta-box-sortables > .postbox',body);
 if(!boxes.length)return;
 for(const box of boxes){
  groups.get(sectionByBox[box.id]||'integrations').boxes.push(box);
 }
 const navigation=node('nav',{class:'ap-workspace-nav','aria-label':'Seções do pedido'});
 const select=node('select',{'aria-label':'Seções do pedido',class:'ap-order-section-select'});
 for(const [id,group] of groups){
  if(!group.boxes.length){groups.delete(id);continue;}
  group.button=button(group.label,()=>show(id));
  group.button.setAttribute('aria-controls',group.boxes.map(box=>box.id).filter(Boolean).join(' '));
  navigation.append(group.button);
  select.append(node('option',{value:id,text:group.label}));
 }
 function show(id){
  if(!groups.has(id))id=groups.keys().next().value;
  for(const [key,{button,boxes}] of groups){
   const active=key===id;
   button.setAttribute('aria-pressed',String(active));
   for(const box of boxes)box.classList.toggle('ap-order-section-hidden',!active);
  }
  select.value=id;
  const url=new URL(location.href);
  url.searchParams.set('section',id);
  history.replaceState(history.state,'',url);
 }
 select.addEventListener('change',()=>show(select.value));
 let revealing=false;
 form.addEventListener('invalid',event=>{
  if(revealing)return;
  const box=event.target.closest('.postbox');
  const match=[...groups].find(([,group])=>group.boxes.includes(box));
  if(!match)return;
  revealing=true;
  show(match[0]);
  queueMicrotask(()=>{revealing=false;});
 },true);
 const save=q('.save_order',form);
 const add=q(':scope > .page-title-action',header.wrap);
 if(add){
  add.classList.add('ap-button','ap-secondary');
  add.textContent='Novo pedido';
  header.actions.append(add);
 }
 if(save)header.actions.append(button(creating?'Criar pedido':'Salvar pedido',()=>save.click(),false));
 body.before(navigation,select);
 show(cfg.section);
 document.body.classList.add('ap-workspace-ready');
}
function coupon(){
 const wrap=q('#wpbody-content>.wrap');
 if(!wrap||!q('#coupon_options',wrap))return;
 const creating=location.pathname.endsWith('/post-new.php');
 const header=heading(creating?'Novo cupom':'Editar cupom',null,{url:cfg.coupons,label:'← Cupons'});
 const add=header&&q(':scope > .page-title-action',header.wrap);
 if(add){
  add.classList.add('ap-button','ap-secondary');
  add.textContent='Novo cupom';
  header.actions.append(add);
 }
 document.body.classList.add('ap-workspace-ready');
}
$(function(){try{({terms,attributes,order,coupon}[cfg.kind]||(()=>{}))();}catch(error){console.error('ArchPanel workspace:',error);}});
})();
