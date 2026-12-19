/* Organize the classic content editor without changing its native form. */
(() => {
'use strict';
const shared=window.ArchPanelWorkspaceControls;
const cfg=window.ArchPanelWorkspace;
if(!shared||cfg?.kind!=='content')return;
const {node,q,all,button,heading}=shared;
function content(){
 const form=q('form#post');
 const body=form&&q('#post-body',form);
 if(!body)return;
 const boxes=all('.meta-box-sortables > .postbox',body);
 const editor=q('#postdivrich',body);
 const title=q('#titlediv',body);
 if(!boxes.length&&!editor&&!title)return;
 const wrap=form.closest('.wrap');
 const original=wrap&&q(':scope > h1',wrap);
 const header=heading(original?.textContent||'Editar conteúdo',null,{url:cfg.contentList,label:'← Lista de conteúdo'});
 if(!header)return;
 const add=q(':scope > .page-title-action',header.wrap);
 if(add){
  add.classList.add('ap-button','ap-secondary');
  header.actions.append(add);
 }
 const groups=new Map([
  ['content',{label:'Conteúdo',elements:[title,editor].filter(Boolean)}],
  ['publish',{label:'Publicação',elements:[]}],
  ['taxonomy',{label:'Organização',elements:[]}],
  ['image',{label:'Imagem destacada',elements:[]}],
  ['history',{label:'Revisões',elements:[]}],
  ['fields',{label:'Campos e extensões',elements:[]}],
 ]);
 const publication=new Set(['submitdiv','authordiv','pageparentdiv','formatdiv','slugdiv','commentstatusdiv','postexcerpt']);
 for(const box of boxes){
  let key='fields';
  if(publication.has(box.id))key='publish';
  else if(box.id==='postimagediv')key='image';
  else if(box.id==='revisionsdiv')key='history';
  else if(q('.categorydiv,.tagsdiv,.taxonomydiv',box))key='taxonomy';
  groups.get(key).elements.push(box);
 }
 for(const [id,group] of groups)if(!group.elements.length)groups.delete(id);
 const bar=node('nav',{class:'ap-workspace-nav ap-content-nav','aria-label':'Seções de edição'});
 const select=node('select',{class:'ap-content-select','aria-label':'Seções de edição'});
 for(const [id,group] of groups){
  group.button=button(group.label,()=>show(id));
  group.button.setAttribute('aria-controls',group.elements.map(element=>element.id).filter(Boolean).join(' '));
  bar.append(group.button);
  select.append(node('option',{value:id,text:group.label}));
 }
 function show(id){
  if(!groups.has(id))id=groups.keys().next().value;
  for(const [key,group] of groups){
   const active=key===id;
   group.button.setAttribute('aria-pressed',String(active));
   for(const element of group.elements)element.classList.toggle('ap-content-hidden',!active);
  }
  select.value=id;
  const target=new URL(location.href);
  target.searchParams.set('archpanel_section',id);
  history.replaceState(history.state,'',target);
 }
 select.addEventListener('change',()=>show(select.value));
 form.addEventListener('invalid',event=>{
  for(const [id,group] of groups)if(group.elements.some(element=>element.contains(event.target))){
   show(id);
   break;
  }
 },true);
 body.before(bar,select);
 const publish=q('#publish',form);
 if(publish)header.actions.append(button('Ações de publicação',()=>{
  show('publish');
  publish.focus();
 },false));
 show(cfg.section);
 document.body.classList.add('ap-workspace-ready');
}

window.jQuery(content);
})();
