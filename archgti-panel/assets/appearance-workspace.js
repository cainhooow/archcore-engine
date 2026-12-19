/* Theme and widget workspaces use the native controls and editing engines. */
(() => {
 'use strict';
 const cfg=window.ArchPanelAppearance;
 if(!cfg)return;

 const wrap=document.querySelector('#wpbody-content > .wrap');
 const title=wrap?.querySelector(':scope > h1');
 if(!title)return;
 const labels={themes:'Temas',install:'Instalar tema',widgets:'Widgets'};
 if(title.firstChild?.nodeType===Node.TEXT_NODE)title.firstChild.nodeValue=labels[cfg.kind]+' ';

 function create(tag,className,text){
  const item=document.createElement(tag);
  if(className)item.className=className;
  if(text)item.textContent=text;
  return item;
 }

 const head=create('header','ap-page-heading ap-appearance-heading');
 const actions=create('div','ap-appearance-actions');
 title.before(head);
 head.append(title,actions);
 for(const action of wrap.querySelectorAll(':scope > .page-title-action')){
  action.classList.add('ap-button');
  if(cfg.kind==='themes')action.textContent='Adicionar tema';
  if(action.classList.contains('upload-view-toggle'))action.textContent='Enviar arquivo ZIP';
  actions.append(action);
 }
 if(cfg.kind==='widgets'){
  const access=document.body.classList.contains('widgets_access');
  const toggle=wrap.querySelector(access?'#access-off':'#access-on');
  if(toggle){
   toggle.classList.add('ap-button','ap-secondary');
   toggle.textContent=access?'Usar arrastar e soltar':'Organizar por teclado';
   actions.append(toggle);
  }
 }

 const bar=create('nav','ap-appearance-nav');
 bar.setAttribute('aria-label','Áreas da aparência');
 for(const entry of cfg.entries){
  if(cfg.kind==='themes'&&entry.kind==='install'&&actions.querySelector('a[href]'))continue;
  const link=create('a','ap-button ap-secondary',entry.label);
  link.href=entry.url;
  if(entry.kind===cfg.kind)link.setAttribute('aria-current','page');
  bar.append(link);
 }
 const separator=wrap.querySelector(':scope > hr.wp-header-end');
 (separator||head).after(bar);
 wrap.classList.add('ap-appearance-workspace');
 document.body.classList.add('ap-appearance-'+cfg.kind);
})();
