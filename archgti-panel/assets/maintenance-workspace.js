/* The WordPress plugin and update handlers own all state changes. */
(() => {
 'use strict';
 const cfg=window.ArchPanelMaintenance;
 if(!cfg)return;
 const wrap=document.querySelector('#wpbody-content > .wrap');
 const title=wrap?.querySelector(':scope > h1, :scope header h1');
 if(!title)return;
 if(title.firstChild?.nodeType===Node.TEXT_NODE){
  title.firstChild.nodeValue={plugins:'Plugins',install:'Adicionar plugins',updates:'Atualizações'}[cfg.kind]+' ';
 }

 function create(tag,className,text){
  const item=document.createElement(tag);
  if(className)item.className=className;
  if(text)item.textContent=text;
  return item;
 }

 const head=title.closest('.ap-list-heading')||create('header','ap-page-heading');
 if(!head.parentNode){
  title.before(head);
  head.append(title);
 }
 head.classList.add('ap-maintenance-heading');
 const actions=create('div','ap-maintenance-actions');
 head.append(actions);
 for(const action of wrap.querySelectorAll('.page-title-action')){
  action.classList.add('ap-button');
  if(cfg.kind==='plugins')action.textContent='Adicionar plugin';
  if(action.classList.contains('upload-view-toggle'))action.textContent='Enviar arquivo ZIP';
  actions.append(action);
 }
 const navigation=create('nav','ap-maintenance-nav');
 navigation.setAttribute('aria-label','Manutenção de plugins');
 for(const route of cfg.routes){
  if(actions.querySelector('a[href]')?.href===route.url)continue;
  const link=create('a','ap-button ap-secondary',route.label);
  link.href=route.url;
  if(cfg.kind===route.kind)link.setAttribute('aria-current','page');
  navigation.append(link);
 }
 head.after(navigation);

 if(cfg.kind==='updates'){
  for(const form of wrap.querySelectorAll('form[name^="upgrade-"]')){
   const descriptions=[];
   let sectionTitle=form.previousElementSibling;
   while(sectionTitle?.matches('p,ul')){
    descriptions.unshift(sectionTitle);
    sectionTitle=sectionTitle.previousElementSibling;
   }
   if(!sectionTitle?.matches('h2')||sectionTitle.classList.length)continue;
   const disclosure=create('details','ap-maintenance-update ap-card');
   const summary=create('summary',null,sectionTitle.textContent.trim());
   const content=create('div','ap-maintenance-update-content');
   sectionTitle.before(disclosure);
   disclosure.append(summary,content);
   content.append(...descriptions,form);
   sectionTitle.remove();
  }
 }
 wrap.classList.add('ap-maintenance-workspace');
})();
