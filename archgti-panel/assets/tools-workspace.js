/* Surface the native tools with a shared navigation and contextual controls. */
(() => {
 'use strict';
 const cfg=window.ArchPanelTools;
 if(!cfg)return;
 const root=document.querySelector('#wpbody-content');
 const wrap=root?.querySelector(':scope > .wrap')||root?.querySelector(':scope > .health-check-body');
 if(!wrap)return;

 function create(tag,className,text){
  const item=document.createElement(tag);
  if(className)item.className=className;
  if(text)item.textContent=text;
  return item;
 }

 const title=wrap.querySelector(':scope > h1, :scope > .ap-list-heading h1');
 let heading;
 if(title){
  const current=cfg.routes.find(item=>item.kind===cfg.kind);
  if(current&&title.firstChild?.nodeType===Node.TEXT_NODE)title.firstChild.nodeValue=current.label+' ';
  heading=title.closest('.ap-list-heading')||create('header','ap-page-heading');
  if(!heading.parentNode){title.before(heading);heading.append(title);}
  heading.classList.add('ap-tools-heading');
 }else{
  heading=root.querySelector(':scope > .health-check-header');
 }
 const nav=create('nav','ap-tools-nav');
 nav.setAttribute('aria-label','Ferramentas de administração');
 const picker=create('select');
 picker.setAttribute('aria-label','Ferramenta');
 for(const item of cfg.routes){
  const link=create('a','ap-button ap-secondary',item.label);
  link.href=item.url;
  if(cfg.kind===item.kind)link.setAttribute('aria-current','page');
  nav.append(link);
  const option=create('option',null,item.label);
  option.value=item.url;
  option.selected=cfg.kind===item.kind;
  picker.append(option);
 }
 picker.addEventListener('change',()=>location.assign(picker.value));
 const locationPicker=create('label','ap-tools-location');
 locationPicker.append(create('span',null,'Ferramenta'),picker);
 if(heading)heading.after(nav,locationPicker);
 else wrap.prepend(nav,locationPicker);

 if(cfg.kind==='logs'){
  const tabs=wrap.querySelector('.nav-tab-wrapper');
  const links=tabs?[...tabs.querySelectorAll('a[href]')]:[];
  if(links.length>1){
   const status=create('select');
   status.setAttribute('aria-label','Seção do status do WooCommerce');
   for(const link of links){
    const option=create('option',null,link.textContent.trim());
    option.value=link.href;
    option.selected=link.matches('.nav-tab-active,[aria-current="page"]');
    status.append(option);
   }
   status.addEventListener('change',()=>location.assign(status.value));
   const controls=create('label','ap-tools-location');
   controls.append(create('span',null,'Status do WooCommerce'),status);
   tabs.classList.add('ap-tools-native-log-tabs');
   tabs.after(controls);
  }
 }

 if(cfg.kind==='import'){
  for(const action of wrap.querySelectorAll('.importers .importer-action a'))action.classList.add('ap-button','ap-secondary');
 }
 if(cfg.kind==='export'){
  const form=wrap.querySelector('#export-filters');
  if(form)form.classList.add('ap-card','ap-export-options');
 }
 if(cfg.kind==='scheduler'||cfg.kind==='logs'){
  const views=wrap.querySelector('ul.subsubsub');
  if(views)views.classList.add('ap-tools-views');
  for(const input of wrap.querySelectorAll('p.search-box input[type=search]')){
   if(!input.placeholder)input.placeholder=cfg.kind==='logs'?'Buscar nos logs':'Buscar ações';
  }
 }
 wrap.classList.add('ap-tools-workspace','ap-tools-'+cfg.kind);
})();
