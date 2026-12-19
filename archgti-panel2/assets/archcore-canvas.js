/* Canvas do Studio: seleção, arrastar e soltar no ponto exato e alça de tamanho. Quem altera o documento é o editor (parent). */
(function(){
var P=parent,drag=null,cur=null,sel=null,REV=+(document.currentScript&&document.currentScript.dataset.rev)||0;
function el(tag,cls){var e=document.createElement(tag);e.className=cls;document.body.append(e);return e}
var ind=el('div','ac-ind'),hint=el('div','ac-hint'),grip=el('div','ac-grip');grip.setAttribute('aria-hidden','true');
function find(id){return document.querySelector('[data-acn="'+CSS.escape(String(id))+'"]')}
function node(x){return x&&x.closest?x.closest('[data-acn]'):null}
function up(n){return node(n.parentElement)}
function rect(n){var r=n.getBoundingClientRect();if(r.width||r.height||getComputedStyle(n).display!=='contents')return r;
 var b=null;[].forEach.call(n.children,function(c){var q=rect(c);if(!q.width&&!q.height)return;b=b?{left:Math.min(b.left,q.left),top:Math.min(b.top,q.top),right:Math.max(b.right,q.right),bottom:Math.max(b.bottom,q.bottom)}:{left:q.left,top:q.top,right:q.right,bottom:q.bottom}});
 if(!b)return r;b.width=b.right-b.left;b.height=b.bottom-b.top;return b}
/* Eixo em que os filhos deste contêiner se sucedem. */
function axis(n){var s=getComputedStyle(n);
 if(s.display.indexOf('flex')>-1)return {x:s.flexDirection.indexOf('row')===0,rev:s.flexDirection.indexOf('reverse')>-1};
 if(s.display.indexOf('grid')>-1)return {x:s.gridTemplateColumns.split(' ').length>1,rev:false};
 return {x:false,rev:false}}
function parentAxis(n){var p=n.parentElement;while(p&&getComputedStyle(p).display==='contents')p=p.parentElement;return p?axis(p):{x:false,rev:false}}
function kids(n){return [].filter.call(n.querySelectorAll('[data-acn]'),function(k){return up(k)===n})}
function before(r,e,a){var first=a.x?e.clientX<r.left+r.width/2:e.clientY<r.top+r.height/2;return a.rev?!first:first}
function can(n){return !!(n&&drag.into.indexOf(n.dataset.acn)>-1)}
function target(e){
 var t=node(e.target),root=document.querySelector('[data-acn]');
 if(!t){if(!root||e.clientY<rect(root).bottom)return null;t=root}
 if(drag.blocked.indexOf(t.dataset.acn)>-1)return {bad:t};
 var p=up(t),r=rect(t),container=t.dataset.c==='1';
 if(p){var a=parentAxis(t),size=a.x?r.width:r.height,at=a.x?e.clientX-r.left:e.clientY-r.top,edge=Math.min(14,size*.2);
  if((!container||at<edge||at>size-edge)&&can(p))return {id:t.dataset.acn,pos:(container?at<edge!==a.rev:before(r,e,a))?'before':'after',box:t,into:p,x:a.x}}
 if(!container||!can(t))return {bad:t};
 var list=kids(t).filter(function(k){return drag.blocked.indexOf(k.dataset.acn)<0}),ax=axis(t);
 if(!list.length)return {id:t.dataset.acn,pos:'inside',box:t,into:t};
 for(var i=0;i<list.length;i++)if(before(rect(list[i]),e,ax))return {id:list[i].dataset.acn,pos:'before',box:list[i],into:t,x:ax.x};
 var last=list[list.length-1];return {id:last.dataset.acn,pos:'after',box:last,into:t,x:ax.x}}
/* Alvo ampliado: abre uma faixa no contêiner sob o ponteiro e só fecha ao fim do arrasto, para o alvo não pular. */
var plus=el('div','ac-zone');plus.setAttribute('aria-hidden','true');plus.append(document.createElement('b'),document.createElement('span'));plus.firstChild.textContent='+';plus.lastChild.textContent='Inserir aqui';
function closeAll(){document.querySelectorAll('.ac-open').forEach(function(x){x.classList.remove('ac-open')});adders()}
/* Botões "+" dos blocos vazios e do bloco selecionado (só no editor; nada vai para o documento). */
function adders(){document.querySelectorAll('.ac-plus,.ac-more').forEach(function(x){x.remove()});if(drag)return;
 var top=document.querySelector('[data-acn][data-c="1"]');if(top&&!up(top)){var q=rect(top),m=el('button','ac-more');m.type='button';m.textContent='+ Inserir elemento';m.dataset.for=top.dataset.acn;m.style.cssText='left:'+(q.left+scrollX+8)+'px;top:'+(q.bottom+scrollY+8)+'px;width:'+Math.max(120,q.width-16)+'px'}
 document.querySelectorAll('[data-acn][data-c="1"]').forEach(function(n){var empty=!n.querySelector('[data-acn]'),s_=sel&&find(sel),mine=n.dataset.acn===sel||(s_&&s_.dataset.c!=='1'&&up(s_)===n&&!!up(n));if(!empty&&!mine)return;var r=rect(n),b=el('button','ac-plus');b.type='button';b.textContent='+';b.dataset.for=n.dataset.acn;b.setAttribute('aria-label','Adicionar widget dentro deste bloco');
  b.style.left=(r.left+scrollX+r.width/2-22)+'px';b.style.top=(r.top+scrollY+(empty?r.height/2-22:r.height-22))+'px'})}
function clear(){ind.style.display=hint.style.display=plus.style.display='none';document.querySelectorAll('.ac-into,.ac-bad').forEach(function(x){x.classList.remove('ac-into','ac-bad')});cur=null}
function show(t){clear();if(!t)return;
 if(t.bad){t.bad.classList.add('ac-bad');return}
 cur=t;t.into.classList.add('ac-into','ac-open');
 var zr=rect(t.into),zone=t.pos==='inside'||(t.into!==t.box&&t.pos==='after'&&kids(t.into).pop()===t.box);
 if(zone){var zh=t.pos==='inside'?zr.height-12:Math.min(zr.height-12,128);plus.style.cssText='display:flex;left:'+(zr.left+scrollX+6)+'px;top:'+(zr.bottom+scrollY-zh-6)+'px;width:'+Math.max(60,zr.width-12)+'px;height:'+zh+'px'}
 var r=rect(t.box),side=t.x&&parentAxis(t.box).rev?(t.pos==='before'?'after':'before'):t.pos;
 var s='display:block;';
 if(t.pos==='inside')s+='left:'+(r.left+scrollX)+'px;top:'+(r.top+scrollY)+'px;width:'+r.width+'px;height:'+r.height+'px;opacity:.15';
 else if(t.x)s+='left:'+((side==='before'?r.left:r.right)+scrollX-2)+'px;top:'+(r.top+scrollY)+'px;width:4px;height:'+r.height+'px';
 else s+='left:'+(r.left+scrollX)+'px;top:'+((t.pos==='before'?r.top:r.bottom)+scrollY-2)+'px;width:'+r.width+'px;height:4px';
 ind.style.cssText=s;ind.dataset.pos=t.pos;ind.dataset.axis=t.x?'x':'y';
 hint.textContent=(t.pos==='inside'?'Dentro deste bloco':t.pos==='before'?'Antes':'Depois');hint.style.cssText='display:'+(t.pos==='inside'?'none':'block')+';left:'+(r.left+scrollX)+'px;top:'+Math.max(0,r.top+scrollY-22)+'px'}
document.addEventListener('dragover',function(e){
 if(!drag)return;e.preventDefault();
 if(e.clientY<60)scrollBy(0,-14);else if(e.clientY>innerHeight-60)scrollBy(0,14);
 var t=target(e);show(t);e.dataTransfer.dropEffect=t&&!t.bad?(drag.move?'move':'copy'):'none'});
document.addEventListener('dragleave',function(e){if(!e.relatedTarget)clear()});
document.addEventListener('drop',function(e){e.preventDefault();var t=cur;clear();if(t)P.postMessage({ac:'drop',target:t.id,pos:t.pos,data:e.dataTransfer.getData('text/plain')},'*');drag=null;closeAll()});
document.addEventListener('dragstart',function(e){var t=node(e.target);if(!t||!up(t)){e.preventDefault();return}e.dataTransfer.setData('text/plain','move:'+t.dataset.acn);e.dataTransfer.effectAllowed='move';P.postMessage({ac:'dragstart',id:t.dataset.acn},'*')});
document.addEventListener('dragend',function(){clear();drag=null;closeAll()});
document.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();P.postMessage({ac:'closemenu'},'*');if(held){held=false;return}var a=e.target.closest&&e.target.closest('.ac-plus,.ac-more');if(a){P.postMessage({ac:'add',id:a.dataset.for},'*');return}var t=node(e.target);P.postMessage({ac:'select',id:t?t.dataset.acn:null},'*')},true);
document.addEventListener('submit',function(e){e.preventDefault()},true);
/* Menu de contexto: botão direito, tecla de menu e toque longo (cancelado por rolagem). */
function menu(n,x,y){if(n)P.postMessage({ac:'menu',id:n.dataset.acn,x:x,y:y},'*')}
var press=null,held=false,pinch=0;
function drop_(){clearTimeout(press);press=null}
document.addEventListener('contextmenu',function(e){var n=node(e.target);if(!n)return;e.preventDefault();if(!held)menu(n,e.clientX,e.clientY)});
document.addEventListener('keydown',function(e){if(e.key==='ContextMenu'||(e.shiftKey&&e.key==='F10')){var n=sel&&find(sel);if(n){e.preventDefault();var r=rect(n);menu(n,r.left+12,r.top+12)}}if(e.key==='Escape')P.postMessage({ac:'escape'},'*')});
document.addEventListener('touchstart',function(e){held=false;drop_();if(e.touches.length===2){pinch=gap(e);return}var n=node(e.target),t=e.touches[0],x=t.clientX,y=t.clientY;if(!n)return;
 press=setTimeout(function(){held=true;menu(n,x,y)},550);press&&(drop_.at={x:x,y:y})},{passive:true});
function gap(e){return Math.hypot(e.touches[0].clientX-e.touches[1].clientX,e.touches[0].clientY-e.touches[1].clientY)}
document.addEventListener('touchmove',function(e){if(e.touches.length===2&&pinch){e.preventDefault();var d=gap(e);if(Math.abs(d/pinch-1)>.08){P.postMessage({ac:'pinch',factor:d/pinch},'*');pinch=d}return}var t=e.touches[0],a=drop_.at;if(a&&Math.hypot(t.clientX-a.x,t.clientY-a.y)>10)drop_()},{passive:false});
document.addEventListener('touchend',function(e){drop_();pinch=0;if(held&&e.cancelable)e.preventDefault()},{passive:false});
document.addEventListener('touchcancel',drop_,{passive:true});addEventListener('scroll',drop_,{passive:true});
document.addEventListener('wheel',function(e){if(e.ctrlKey){e.preventDefault();P.postMessage({ac:'pinch',factor:e.deltaY<0?1.1:1/1.1},'*')}},{passive:false});
function place(){var n=sel&&find(sel);if(!n||!up(n)){grip.style.display='none';return}var r=rect(n);grip.style.cssText='display:block;left:'+(r.right+scrollX-9)+'px;top:'+(r.bottom+scrollY-9)+'px'}
grip.addEventListener('pointerdown',function(e){var n=find(sel);if(!n)return;e.preventDefault();grip.setPointerCapture(e.pointerId);var r=rect(n),x=e.clientX,y=e.clientY,w=r.width,h=r.height;
 function move(ev){w=Math.max(20,Math.round(r.width+ev.clientX-x));h=Math.max(20,Math.round(r.height+ev.clientY-y));n.style.width=w+'px';n.style.height=h+'px';place()}
 function end(){grip.removeEventListener('pointermove',move);grip.removeEventListener('pointerup',end);if(Math.round(w)!==Math.round(r.width)||Math.round(h)!==Math.round(r.height))P.postMessage({ac:'resize',id:sel,w:Math.round(w),h:Math.round(h)},'*')}
 grip.addEventListener('pointermove',move);grip.addEventListener('pointerup',end)});
addEventListener('resize',function(){place();adders()});addEventListener('load',function(){place();adders()});
window.addEventListener('message',function(e){var d=e.data;if(e.source!==parent||!d)return;
 if(d.ac==='zoom'&&d.z>0){var rs=document.documentElement.style;rs.setProperty('--acz',d.z);rs.setProperty('--acg',matchMedia('(pointer:coarse)').matches?'1.45':'1');place();adders()}
 if(d.ac==='drag'){drag={blocked:d.blocked,into:d.into,move:d.move};document.querySelectorAll('.ac-plus,.ac-more').forEach(function(x){x.remove()})}
 if(d.ac==='dragend'){drag=null;clear();closeAll()}
 if(d.ac==='sel'){sel=d.id;document.querySelectorAll('.ac-sel').forEach(function(x){x.classList.remove('ac-sel')});var n=d.id&&find(d.id);if(n){n.classList.add('ac-sel')}
  if(!matchMedia('(pointer:coarse)').matches)document.querySelectorAll('[data-acn]').forEach(function(x){if(up(x))x.setAttribute('draggable','true')});place();adders()}});
/* Tratadores registrados: avisa o editor (com a revisão do quadro) para liberar a interação. */
P.postMessage({ac:'ready',rev:REV},'*');
})();
