(()=>{'use strict';
const config=window.ArchPanelConfig||{},body=document.body,$=(s,r=document)=>r.querySelector(s),$$=(s,r=document)=>[...r.querySelectorAll(s)];
window.ArchPanelRestUrl=(base,endpoint)=>{
 const url=new URL(base,location.href);
 const queryStart=endpoint.indexOf('?');
 const path=queryStart===-1?endpoint:endpoint.slice(0,queryStart);
 const join=(root,tail)=>root.replace(/\/$/,'')+'/'+tail.replace(/^\//,'');
 if(url.searchParams.has('rest_route'))url.searchParams.set('rest_route',join(url.searchParams.get('rest_route'),path));
 else url.pathname=join(url.pathname,path);
 if(queryStart!==-1){
  for(const [key,value] of new URLSearchParams(endpoint.slice(queryStart+1))) {
   if(key!=='rest_route')url.searchParams.append(key,value);
  }
 }
 return url;
};
const storageKey='archpanel:'+config.user+':',motion=matchMedia('(prefers-color-scheme: dark)');
let lastTrigger=null,drawerTrigger=null,drawerFocus=null,openDialog=null,restoreScroll=0;
function storage(name,value){try{if(value===undefined)return JSON.parse(localStorage.getItem(storageKey+name)||'null');localStorage.setItem(storageKey+name,JSON.stringify(value));}catch(e){return null;}}
function theme(){const t=document.documentElement.dataset.apPreference;document.documentElement.dataset.apTheme=t==='system'?(motion.matches?'dark':'light'):t;}
motion.addEventListener('change',theme);
if(storage('collapsed'))body.classList.add('ap-collapsed');
$('[data-ap-collapse]')?.addEventListener('click',e=>{body.classList.toggle('ap-collapsed');const collapsed=body.classList.contains('ap-collapsed');storage('collapsed',collapsed);e.currentTarget.setAttribute('aria-expanded',String(!collapsed));e.currentTarget.setAttribute('aria-label',collapsed?'Expandir navegação':'Recolher navegação');});
function setFab(open){$$('[data-ap-open="ap-actions"]').forEach(el=>el.setAttribute('aria-expanded',String(open)));const icon=$('.ap-fab .ap-icon');if(icon)icon.style.transform=open?'rotate(45deg)':'';}
function dialogClose(fromBack=false){if(!openDialog)return;const d=openDialog;openDialog=null;if(d.open)d.close();setFab(false);if(!fromBack&&history.state?.archpanelDialog===d.id)history.back();lastTrigger?.focus();}
function dialogOpen(id,trigger){const d=document.getElementById(id);if(!d||d.tagName!=='DIALOG')return;if(openDialog)dialogClose(true);lastTrigger=trigger;openDialog=d;d.showModal();history.pushState({...history.state,archpanelDialog:id},'');if(id==='ap-actions')setFab(true);if(id==='ap-search'){search('');$('[data-ap-search]',d).focus();}}
$$('[data-ap-open]').forEach(el=>el.addEventListener('click',()=>dialogOpen(el.dataset.apOpen,el)));
$$('[data-ap-close]').forEach(el=>el.addEventListener('click',()=>dialogClose()));
$$('.ap-dialog').forEach(d=>{d.addEventListener('cancel',e=>{e.preventDefault();dialogClose();});d.addEventListener('click',e=>{if(e.target===d){const r=d.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialogClose();}});});
function drawer(open){body.classList.toggle('ap-drawer-open',open);$('[data-ap-drawer-close]').hidden=!open;$('[data-ap-drawer]')?.setAttribute('aria-expanded',String(open));const sidebar=$('#ap-sidebar');if(open){drawerFocus=document.activeElement;restoreScroll=window.scrollY;body.style.overflow='hidden';sidebar.setAttribute('role','dialog');sidebar.setAttribute('aria-modal','true');$$('#wpbody,#wpadminbar,#wpfooter,.ap-topbar,.ap-bottom-nav').forEach(el=>el.inert=true);$$('input,button,a,summary',sidebar).find(el=>el.getClientRects().length&&!el.disabled)?.focus();history.pushState({...history.state,archpanelDrawer:true},'');}else{body.style.overflow='';sidebar.removeAttribute('role');sidebar.removeAttribute('aria-modal');$$('#wpbody,#wpadminbar,#wpfooter,.ap-topbar,.ap-bottom-nav').forEach(el=>el.inert=false);drawerFocus?.focus();}}
$('[data-ap-drawer]')?.addEventListener('click',e=>{drawerTrigger=e.currentTarget;drawer(true);});
$$('[data-ap-drawer-close],[data-ap-drawer-dismiss]').forEach(el=>el.addEventListener('click',()=>{drawer(false);if(history.state?.archpanelDrawer)history.back();}));
window.addEventListener('popstate',()=>{if(openDialog)dialogClose(true);if(body.classList.contains('ap-drawer-open'))drawer(false);});
window.addEventListener('keydown',e=>{if((e.metaKey||e.ctrlKey)&&e.key==='k'){e.preventDefault();dialogOpen('ap-search',$('[data-ap-open="ap-search"]'));}if(e.key==='Escape'&&body.classList.contains('ap-drawer-open')){drawer(false);if(history.state?.archpanelDrawer)history.back();}if(e.key==='Tab'&&body.classList.contains('ap-drawer-open')){const list=$$('a,button,input,summary',$('#ap-sidebar')).filter(el=>el.getClientRects().length&&!el.disabled);const first=list[0],last=list.at(-1);if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}}});
matchMedia('(min-width:1024px)').addEventListener('change',e=>{if(e.matches&&body.classList.contains('ap-drawer-open'))drawer(false);});
function search(query){const target=$('[data-ap-search-results]');target.replaceChildren();const q=query.toLocaleLowerCase('pt-BR').trim(),seen=new Set();(config.search||[]).filter(item=>item.label.toLocaleLowerCase('pt-BR').includes(q)).filter(item=>{if(seen.has(item.url))return false;seen.add(item.url);return true;}).slice(0,35).forEach(item=>{const a=document.createElement('a');a.href=item.url;a.textContent=item.label;target.append(a);});if(!target.childElementCount)target.textContent='Nenhuma página encontrada.';}
$('[data-ap-search]')?.addEventListener('input',e=>search(e.target.value));
$('[data-ap-menu-search]')?.addEventListener('input',e=>{const q=e.target.value.toLocaleLowerCase('pt-BR');$$('.ap-nav-group').forEach(group=>{group.hidden=!group.textContent.toLocaleLowerCase('pt-BR').includes(q);if(q&&!group.hidden)group.open=true;});$$('#ap-sidebar [data-ap-primary] .ap-nav-row').forEach(row=>row.hidden=!row.textContent.toLocaleLowerCase('pt-BR').includes(q));$$('#ap-sidebar [data-ap-primary] .ap-nav-section').forEach(title=>{let n=title.nextElementSibling,any=false;while(n&&!n.classList.contains('ap-nav-section')){any=any||!n.hidden;n=n.nextElementSibling}title.hidden=!any});const tech=$('.ap-nav-tech');if(tech&&q)tech.open=true;});
// Favorites reference the server-provided, capability-filtered links only.
let favorites=storage('favorites')||[];const allowed=new Map((config.search||[]).map(x=>[x.url,x.label]));
function renderFavorites(){favorites=favorites.filter(url=>allowed.has(url));const list=$('[data-ap-favorite-list]');if(!list)return;list.replaceChildren();favorites.forEach(url=>{const a=document.createElement('a');a.href=url;a.className='ap-nav-link';a.textContent=allowed.get(url);list.append(a);});$('.ap-favorites').hidden=!favorites.length;$$('[data-ap-favorite]').forEach(btn=>btn.setAttribute('aria-pressed',String(favorites.includes(btn.dataset.apFavorite))));}
// Some integrations rewrite their native menu links after PHP admin_menu. Preserve those final URLs too.
function syncNativeNavigation(){const admin=new URL(config.admin||'./',location.href),known=new Set($$('.ap-nav-group a[href]').map(a=>a.href));
for(const native of $$('#adminmenu>li')){const top=native.querySelector('a.menu-top');if(!top)continue;const name=(top.querySelector('.wp-menu-name')||top).cloneNode(true);name.querySelectorAll('span').forEach(n=>n.remove());const label=name.textContent.trim();if(!label||label==='ArchPanel')continue;let group=$$('.ap-nav-group').find(g=>g.dataset.apNativeLabel?.toLocaleLowerCase('pt-BR')===label.toLocaleLowerCase('pt-BR'));
for(const source of [top,...native.querySelectorAll('.wp-submenu a[href]')]){let url;try{url=new URL(source.href,location.href)}catch(e){continue}if(url.origin!==admin.origin||!url.pathname.startsWith(admin.pathname)||url.href.endsWith('#')||known.has(url.href))continue;const text=source===top?label:source.textContent.trim();if(!text)continue;if(!group){group=document.createElement('details');group.className='ap-nav-group';group.dataset.apNativeLabel=label;const summary=document.createElement('summary');summary.textContent=label;group.append(summary);($('.ap-nav-tech')||$('#ap-sidebar nav')).append(group)}const link=document.createElement('a');link.className='ap-nav-link';link.href=url.href;link.textContent=text;group.append(link);known.add(url.href);config.search.push({label:label+' / '+text,url:url.href});allowed.set(url.href,text);}}
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',syncNativeNavigation,{once:true});else syncNativeNavigation();window.addEventListener('load',syncNativeNavigation,{once:true});
$$('[data-ap-favorite]').forEach(btn=>btn.addEventListener('click',()=>{const url=btn.dataset.apFavorite;favorites=favorites.includes(url)?favorites.filter(x=>x!==url):[...favorites,url].slice(-16);storage('favorites',favorites);renderFavorites();}));renderFavorites();
$$('.ap-bottom-item[href]').forEach(a=>{if(new URL(a.href).searchParams.get('route')===$('#ap-app')?.dataset.apRoute)a.setAttribute('aria-current','page');});
// Keep controls clear of the software keyboard while retaining safe-area padding.
if(window.visualViewport){const resizeViewport=()=>{const keyboard=innerHeight-window.visualViewport.height>150;body.style.setProperty('--ap-viewport-height',window.visualViewport.height+'px');const nav=$('.ap-bottom-nav');if(nav)nav.hidden=keyboard;body.classList.toggle('ap-keyboard-open',keyboard);};window.visualViewport.addEventListener('resize',resizeViewport);resizeViewport();}
if(body.classList.contains('ap-app-page'))$('#wpbody')?.setAttribute('tabindex','-1');
// Preserve actual third-party notices and their controls in the notification center.
function collectNotices(){
 const target=$('[data-ap-notices]');
 if(!target)return;
 const notices=$$('#wpbody-content .notice, #wpbody-content div.updated, .hostinger-onboarding-reminder').filter(
  notice=>!notice.closest('form,.ap-card,dialog')&&!notice.matches('.notice-error,.notice-warning,.notice-success,div.error,#message,#moderated')
 );
 for(const notice of notices){
  notice.classList.remove('notice','updated','error');
  notice.classList.add('ap-preserved-notice');
  target.append(notice);
 }
 const count=target.querySelectorAll(':scope > .ap-preserved-notice').length;
 $('[data-ap-no-notices]',target).hidden=count>0;
 if(!count)return;
 const button=$('[data-ap-open="ap-notifications"]');
 button.setAttribute('aria-label',count===1?'Notificações: 1 aviso':`Notificações: ${count} avisos`);
 const badge=document.createElement('span');
 badge.className='ap-notification-count';
 badge.textContent=count;
 badge.setAttribute('aria-hidden','true');
 button.append(badge);
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>setTimeout(collectNotices,0),{once:true});else setTimeout(collectNotices,0);
})();
