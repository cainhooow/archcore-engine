/* Keep the native moderation tables, actions and reply editor. */
(() => {
 'use strict';
 const cfg=window.ArchPanelModeration;
 if(!cfg)return;
 const wrap=document.querySelector('#wpbody-content > .wrap');
 if(!wrap)return;
 let title=wrap.querySelector('h1');
 if(!title&&cfg.kind==='reviews'){
  const previous=wrap.querySelector(':scope > h2');
  if(previous){
   title=document.createElement('h1');
   previous.replaceWith(title);
  }
 }
 if(!title)return;

 const head=title.closest('.ap-list-heading')||document.createElement('header');
 if(!head.parentNode){
  title.before(head);
  head.append(title);
 }
 head.classList.add('ap-page-heading','ap-moderation-heading');
 title.textContent=cfg.title;

 if(cfg.routes.length>1||cfg.kind==='edit'){
  const nav=document.createElement('nav');
  nav.className='ap-moderation-nav';
  nav.setAttribute('aria-label','Áreas de moderação');
  for(const route of cfg.routes){
   const link=document.createElement('a');
   link.className='ap-button ap-secondary';
   link.textContent=route.label;
   link.href=route.url;
   if(route.kind===cfg.kind)link.setAttribute('aria-current','page');
   nav.append(link);
  }
  head.after(nav);
 }

 const statuses=wrap.querySelector(':scope > ul.subsubsub');
 if(statuses){
  const nav=document.createElement('nav');
  nav.setAttribute('aria-label','Status de moderação');
  nav.className='ap-moderation-status';
  statuses.before(nav);
  nav.append(statuses);
 }
 const search=wrap.querySelector('input[type=search]');
 if(search)search.placeholder=cfg.kind==='reviews'?'Buscar avaliações':'Buscar comentários';
 wrap.classList.add('ap-moderation-workspace');
 document.body.classList.add('ap-moderation-ready');
})();
