/* ArchCore Studio — editor visual. Cliente do archcore/v1 (schema, registro, renderização e armazenamento do Core). Sem innerHTML com dados. */
(function(){
'use strict';
var B=JSON.parse(document.getElementById('ac-boot').textContent),R=B.rest.replace(/\/$/,'');
var $=function(s,r){return (r||document).querySelector(s)};
function h(t,a){var e=document.createElement(t);a=a||{};for(var k in a){var v=a[k];if(k==='class')e.className=v;else if(k.slice(0,2)==='on')e.addEventListener(k.slice(2),v);else if(v===true)e.setAttribute(k,'');else if(v!==false&&v!=null)e.setAttribute(k,v)}
 for(var i=2;i<arguments.length;i++){var c=arguments[i];if(c==null||c===false)continue;if(Array.isArray(c))c.flat(Infinity).forEach(function(x){x!=null&&x!==false&&e.append(x)});else e.append(c.nodeType?c:document.createTextNode(c))}return e}
var SERVER_REVISIONS={};
function api(p,m,b){var match=p.match(/^\/layouts\/(\d+)(?:\/(publish|rollback|meta|trash))?$/),rev=match&&SERVER_REVISIONS[match[1]],extra=rev&&m&&m!=='GET'?{'X-ArchCore-Revision':rev}:{};return fetch(R+p,{method:m||'GET',credentials:'same-origin',headers:Object.assign({'X-WP-Nonce':B.nonce},extra,b?{'Content-Type':'application/json'}:{}),body:b?JSON.stringify(b):undefined}).then(function(r){return r.json().then(function(j){if(!r.ok){var err=new Error(humanError(j&&j.message||('Erro '+r.status)));err.code=j&&j.code;if(S.booted&&(r.status===401||/cookie_invalid_nonce|not_logged_in/.test(err.code||'')))expired();throw err}if(match&&r.headers.get('X-ArchCore-Revision'))SERVER_REVISIONS[match[1]]=r.headers.get('X-ArchCore-Revision');return j},function(){if(!r.ok)throw new Error('Erro '+r.status);return {}})})}
function humanError(message){return String(message).replace(/'([^']+)'/g,function(_,key){return '“'+(S.comps[key]?S.comps[key].label:lbl(key))+'”'}).replace(/Versão de schema/g,'Versão de estrutura').replace(/prop desconhecida/g,'propriedade desconhecida')}
function wp(p){return fetch(B.wp.replace(/\/$/,'')+p,{credentials:'same-origin',headers:{'X-WP-Nonce':B.nonce}}).then(function(r){return r.json().then(function(j){if(!r.ok)throw new Error(j.message||'Não foi possível carregar a biblioteca.');return j})})}
var S={layouts:[],cur:null,doc:null,sel:null,dev:matchMedia('(max-width:700px)').matches?'mobile':'desktop',hist:[],fut:[],comps:{},sources:[],tab:'comp',status:'',dirty:false,revs:[],presets:{},terms:[],q:'',kindF:'all',saving:null,pv:null,html:null,head:'',version:0,inflight:null,previewVersion:0,pend:0,frameRev:0,cvRev:0,booted:false,waiters:[],prevErr:false};
var uid=function(){return 'n'+Math.random().toString(36).slice(2,10)};
var clone=function(x){return JSON.parse(JSON.stringify(x))};
/* O PHP devolve objeto vazio como [], e chaves gravadas num array somem no JSON. */
function walk(n,f,p){if(Array.isArray(n.props))n.props={};f(n,p);(n.children||[]).forEach(function(c){walk(c,f,n)})}
function find(id){var r=null;if(S.doc)walk(S.doc.root,function(n,p){if(n.id===id)r={n:n,p:p}});return r}
function toast(m,bad){var t=h('div',{class:'t'+(bad?' bad':''),role:'status'},m);document.body.append(t);setTimeout(function(){t.remove()},3500)}
/* ---------- histórico / salvamento / prévia ---------- */
function commit(fn){S.hist.push(clone(S.doc));if(S.hist.length>60)S.hist.shift();S.fut=[];fn();changed()}
function changed(){S.version++;S.dirty=true;S.status='Alterações não salvas';backup();schedule();render(true)}
function undo(){if(!S.hist.length)return;S.fut.push(clone(S.doc));S.doc=S.hist.pop();changed()}
function redo(){if(!S.fut.length)return;S.hist.push(clone(S.doc));S.doc=S.fut.pop();changed()}
function schedule(){clearTimeout(S.saving);S.saving=setTimeout(function(){save().catch(function(){})},1500);clearTimeout(S.pv);S.pv=setTimeout(function(){S.pv=null;preview()},250);ready_()}
function save(){
 clearTimeout(S.saving);if(S.inflight)return S.inflight.then(save);
 if(!S.cur||!S.dirty)return Promise.resolve();
 var id=S.cur.id,d=clone(S.doc),version=S.version;S.status='Salvando…';top_();
 S.inflight=api('/layouts/'+id,'PUT',{document:d}).then(function(){
  if(S.cur&&S.cur.id===id&&S.version===version){forget(id);S.dirty=false;S.status='Rascunho salvo às '+new Date().toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})}
 }).catch(function(e){S.status='Não salvo: '+e.message;toast(S.status,1);if(e.code==='archcore_conflict')conflict(id);throw e}).finally(function(){S.inflight=null;top_()});
 return S.inflight.then(function(){if(S.cur&&S.cur.id===id&&S.dirty)return save()});
}
function preview(){if(!S.cur)return;var id=S.cur.id,v=++S.previewVersion;S.pend++;S.prevErr=false;ready_();
 return api('/layouts/'+id+'/preview','POST',{document:clone(S.doc)}).then(function(j){if(S.cur&&S.cur.id===id&&v===S.previewVersion){S.html=j.html;S.head=j.head;frame()}}).catch(function(e){S.prevErr=true;toast('Prévia: '+e.message,1)}).then(function(){S.pend--;ready_()})}
/* Prontidão determinística: documento carregado, prévia resolvida, canvas montado e com tratadores registrados (confirmação do próprio canvas). */
function isReady(){if(!S.booted)return false;if(!S.cur)return true;return !!(S.html!=null&&!S.pv&&!S.pend&&S.frameRev>0&&S.cvRev===S.frameRev&&$('#cv'))}
function ready_(){var ok=isReady(),dead=S.booted&&S.cur&&!S.pend&&!S.pv&&S.html==null&&S.prevErr;document.documentElement.dataset.acReady=ok?'1':dead?'err':'0';if(ok||dead)S.waiters.splice(0).forEach(function(r){r(ok)})}
S.whenReady=function(){return new Promise(function(r){S.waiters.push(r);ready_()})};
/* ---------- canvas ---------- */
var IF_CSS="[data-acn]:hover{outline:1.5px dashed #888;outline-offset:-1px}.ac-sel{outline:2px solid #111!important;outline-offset:-2px}[data-c]:empty{min-height:56px;outline:1.5px dashed #999;outline-offset:-2px}.ac-x--empty{padding:10px;font:12px system-ui;color:#777;background:#f3f3f1;border-radius:8px}.ac-into{outline:2px dashed #1d6ff2!important;outline-offset:-2px}.ac-bad{outline:2px solid #c62828!important;outline-offset:-2px;cursor:not-allowed}.ac-ind{display:none;position:absolute;background:#1d6ff2;z-index:99998;pointer-events:none;border-radius:2px}.ac-hint{display:none;position:absolute;z-index:99999;pointer-events:none;background:#1d6ff2;color:#fff;font:11px system-ui;padding:2px 6px;border-radius:4px}.ac-grip{display:none;position:absolute;z-index:99999;width:18px;height:18px;border-radius:50%;background:#111;border:2px solid #fff;cursor:nwse-resize;touch-action:none;transform:scale(calc(var(--acg,1)/var(--acz,1)))}body.archcore{margin:0;padding:0 0 64px}[data-c].ac-open{padding-bottom:140px!important;min-height:152px}.ac-zone{display:none;position:absolute;z-index:99999;box-sizing:border-box;pointer-events:none;flex-direction:column;align-items:center;justify-content:center;gap:6px;border:3px dashed #3b7bff;border-radius:10px;background:rgba(59,123,255,.1);color:#2f6fe8;font:600 15px system-ui}.ac-zone b{display:flex;align-items:center;justify-content:center;width:46px;height:46px;border-radius:50%;background:#3b7bff;color:#fff;font:400 32px/1 system-ui}.ac-plus{position:absolute;z-index:99997;width:44px;height:44px;border-radius:50%;border:2px solid #fff;background:#1d6ff2;color:#fff;font:600 24px/1 system-ui;cursor:pointer;padding:0}.ac-more{position:absolute;z-index:9;min-height:56px;border:1.5px dashed #3b7bff;border-radius:10px;background:rgba(59,123,255,.07);color:#1d6ff2;font:600 13px system-ui;cursor:pointer}body.archcore{padding-bottom:96px}";
var W={desktop:'1366px',tablet:'768px',mobile:'375px'};
function frame(){var f=$('#cv');if(!f||S.html==null)return;var had=document.querySelector('.sk');document.querySelectorAll('.sk').forEach(function(n){n.remove()});if(had&&!S.sel)setTimeout(function(){render(false)},0);var sy=0;try{sy=f.contentWindow.scrollY}catch(e){}
 S.frameRev++;S.cvRev=0;ready_();var rev=S.frameRev;f.onload=function(){try{f.contentWindow.scrollTo(0,sy)}catch(e){}f.contentWindow.postMessage({ac:'zoom',z:S.zoom||1},'*');f.contentWindow.postMessage({ac:'sel',id:S.sel},'*')};
 f.srcdoc='<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+S.head+'<style>'+IF_CSS+'</style></head><body class="archcore">'+S.html+'<script src="'+B.canvas+'" data-rev="'+rev+'"><\/script></body></html>'}
window.addEventListener('message',function(e){var f=$('#cv'),d=e.data;if(!f||e.source!==f.contentWindow||!d||!d.ac)return;
 if(d.ac==='ready'){if(+d.rev===S.frameRev){S.cvRev=S.frameRev;f.contentWindow.postMessage({ac:'sel',id:S.sel},'*');ready_()}return}
 if(d.ac==='select'){if(d.id&&!find(d.id))return;S.sel=d.id;render(false);var f=$('#cv');f&&f.contentWindow.postMessage({ac:'sel',id:S.sel},'*')}
 if(d.ac==='add'&&find(d.id)){S.addPos=null;S.addTo=d.id;S.sel=d.id;S.tab='comp';render(true);if(window.__acView)window.__acView('left');var q=$('#side input[type=search]');q&&q.focus()}
 if(d.ac==='menu'&&find(d.id)){S.sel=d.id;render(false);var fr=$('#cv'),b=fr.getBoundingClientRect(),z=S.zoom||1;fr.contentWindow.postMessage({ac:'sel',id:d.id},'*');ctxMenu(d.id,b.left+d.x*z,b.top+d.y*z)}
 if(d.ac==='closemenu')closeMenu();
 if(d.ac==='escape'){closeMenu();hideTip()}
 if(d.ac==='pinch'&&d.factor>0)setZoom((S.zoom||1)*d.factor);
 if(d.ac==='dragstart'&&find(d.id))sendDrag('move:'+d.id);
 if(d.ac==='resize'&&find(d.id)&&d.w>0&&d.h>0){S.sel=d.id;commit(function(){var n=find(d.id).n;setProp(n,'st_w',Math.min(9999,d.w|0)+'px');setProp(n,'st_h',Math.min(9999,d.h|0)+'px')})}
 if(d.ac==='drop'&&typeof d.data==='string'&&['inside','before','after'].includes(d.pos))dropAt(d.target,d.pos,d.data)});
/* ---------- criação / movimentação de nós ---------- */
function defaults(type){var c=S.comps[type],p={};if(c)for(var k in c.props){var d=c.props[k].default;if(d!==undefined&&d!==null&&d!=='')p[k]=d}return p}
function newNode(type){var n={id:uid(),type:type,props:defaults(type),children:[]};if(type==='columns')for(var i=0;i<(n.props.cols||2);i++)n.children.push(newNode('container'));return n}
function isDesc(a,b){var r=false;walk(a,function(n){if(n.id===b)r=true});return r}
function destination(node,targetId,pos){var t=find(targetId);if(!t)return null;if(pos==='inside'&&!S.comps[t.n.type].container)pos='after';var parent=pos==='inside'?t.n:t.p;if(!parent)return null;var c=S.comps[parent.type];if(Array.isArray(c.allowed_children)&&!c.allowed_children.includes(node.type))return null;return {t:t,pos:pos}}
function place(node,targetId,pos){var dest=destination(node,targetId,pos);if(!dest)return false;var t=dest.t;pos=dest.pos;
 if(pos==='inside'){if(!S.comps[t.n.type].container)pos='after';else{(t.n.children=t.n.children||[]).push(node);return true}}
 if(!t.p)return false;var i=t.p.children.indexOf(t.n);t.p.children.splice(pos==='before'?i:i+1,0,node);return true}
/* O canvas precisa saber, antes de soltar, onde o item arrastado é aceito. */
function sendDrag(data){var f=$('#cv'),m=String(data).split(':');if(!f||!S.doc)return;var moving=m[0]==='move'&&find(m[1]),type=moving?moving.n.type:m[1],blocked=[],into=[];
 if(moving)walk(moving.n,function(n){blocked.push(n.id)});
 walk(S.doc.root,function(n){var c=S.comps[n.type];if(c&&c.container&&blocked.indexOf(n.id)<0&&(!Array.isArray(c.allowed_children)||c.allowed_children.includes(type)))into.push(n.id)});
 f.contentWindow.postMessage({ac:'drag',blocked:blocked,into:into,move:!!moving},'*')}
function startDrag(e,data,label){hideTip();S.addTo=null;e.dataTransfer.setData('text/plain',data);e.dataTransfer.effectAllowed=data.indexOf('new:')===0?'copy':'move';
 var chip=h('div',{class:'dragchip'},label);document.body.append(chip);e.dataTransfer.setDragImage(chip,12,12);setTimeout(function(){chip.remove()},0);sendDrag(data)}
document.addEventListener('dragend',function(){var f=$('#cv');f&&f.contentWindow.postMessage({ac:'dragend'},'*')});
function setProp(n,k,v){if(S.dev==='desktop'){if(v==='')delete n.props[k];else n.props[k]=v;return}
 n.responsive=n.responsive||{};var r=n.responsive[S.dev]=n.responsive[S.dev]||{};if(v==='')delete r[k];else r[k]=v;if(!Object.keys(r).length)delete n.responsive[S.dev];if(!Object.keys(n.responsive).length)delete n.responsive}
function moveInto(id,parentId){if(blocked(id)||blocked(parentId))return;var s=find(id),t=find(parentId);if(!s||!s.p||!t||isDesc(s.n,parentId)||!destination(s.n,parentId,'inside')){toast('Este elemento não pode ser inserido nesse local.',1);return}commit(function(){s.p.children.splice(s.p.children.indexOf(s.n),1);(t.n.children=t.n.children||[]).push(s.n);S.sel=id})}
/* Teclado na árvore: Alt+setas movem, entram no bloco anterior ou saem do bloco atual. */
function keyMove(id,key){var s=find(id);if(!s||!s.p)return;var i=s.p.children.indexOf(s.n);
 if(key==='ArrowUp')mv(id,-1);else if(key==='ArrowDown')mv(id,1);
 else if(key==='ArrowRight'){var prev=s.p.children[i-1];if(prev&&S.comps[prev.type].container)moveInto(id,prev.id)}
 else if(key==='ArrowLeft'){var g=find(s.p.id);if(g.p)dropAt(s.p.id,'after','move:'+id)}
 S.sel=id;var r=$('.tree .row.on');r&&r.focus()}
function dropAt(target,pos,data){var m=(data||'').split(':');if(pos==='inside'&&blocked(target))return;if(m[0]==='new'){if(!S.comps[m[1]])return;commit(function(){var n=newNode(m[1]);if(place(n,target,pos))S.sel=n.id})}
 else if(m[0]==='move'){var s=find(m[1]);if(!s||!s.p||m[1]===target||isDesc(s.n,target)||blocked(m[1]))return;if(!destination(s.n,target,pos)){toast('Este elemento não pode ser inserido nesse local.',1);return}commit(function(){s.p.children.splice(s.p.children.indexOf(s.n),1);place(s.n,target,pos);S.sel=s.n.id})}}
function addSel(type){var to=S.addTo&&find(S.addTo);
 if(to&&!destination(newNode(type),to.n.id,'inside')){toast('Este bloco não aceita esse widget.',1);return}
 var t=to||(S.sel&&find(S.sel))||{n:S.doc.root},n=newNode(type),side=to&&S.addPos;S.addPos=null;
 if(side&&destination(n,t.n.id,side)){S.addTo=null;S.itab='content';commit(function(){place(n,t.n.id,side);S.sel=n.id});if(window.__acView)window.__acView('center');return}if(!destination(n,t.n.id,'inside')&&!destination(n,t.n.id,'after')){toast('Este widget não pode ser inserido aqui.',1);return}
 if(!to&&!S.sel)toast('Adicionado ao fim da página.');S.addTo=null;S.itab='content';
 commit(function(){if(!place(n,t.n.id,'inside'))place(n,t.n.id,'after');S.sel=n.id});var f=$('#cv');if(f&&window.__acView)window.__acView('center')}
function dup(id){var s=find(id);if(!s||!s.p)return;commit(function(){var c=clone(s.n);walk(c,function(n){n.id=uid()});s.p.children.splice(s.p.children.indexOf(s.n)+1,0,c);S.sel=c.id})}
/* Outra sessão gravou o modelo: sem uma saída aqui, abrir de novo tentaria salvar e falharia para sempre. */
function conflict(id){if($('dialog.conflict'))return;clearTimeout(S.saving);
 var mine=clone(S.doc),title=S.cur.title,d;
 function leave(next){S.dirty=false;clearTimeout(S.saving);d.close();return next().catch(function(e){S.dirty=true;toast(e.message,1)})}
 d=h('dialog',{class:'dlg conflict','aria-label':'Modelo alterado em outro lugar'},h('h3',{},'Este modelo foi alterado em outro lugar'),
  h('p',{},'Suas últimas mudanças ainda não foram salvas. Escolha o que fazer.'),
  h('p',{},btn('Guardar as minhas em uma cópia',function(){leave(function(){var nid;return api('/layouts','POST',{title:(title+' (minha cópia)').slice(0,200),kind:mine.kind}).then(function(r){nid=r.id;return api('/layouts/'+nid,'PUT',{document:mine})}).then(loadList).then(function(){return open(nid)})})},'pri')),
  h('p',{},btn('Abrir a versão mais recente e descartar as minhas',function(){leave(function(){return loadList().then(function(){return open(id)})})})),
  h('p',{},btn('Decidir depois',function(){d.close()})));
 document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
function del(id){var s=find(id);if(!s||!s.p||blocked(id))return;commit(function(){s.p.children.splice(s.p.children.indexOf(s.n),1);S.sel=s.p.id})}
function mv(id,d){var s=find(id);if(!s||!s.p||blocked(id))return;var i=s.p.children.indexOf(s.n),j=i+d;if(j<0||j>=s.p.children.length)return;commit(function(){s.p.children.splice(i,1);s.p.children.splice(j,0,s.n)})}
/* ---------- carregamento ---------- */
function loadList(){return api('/layouts').then(function(l){S.layouts=l})}
function open(id){return save().then(function(){return api('/layouts/'+id)}).then(function(j){var l=S.layouts.find(function(x){return x.id===id})||{id:id,title:'#'+id,kind:'page'};
 S.cur=l;S.doc=j.draft||j.live;S.revs=j.revisions||[];S.hist=[];S.fut=[];S.sel=null;S.html=null;S.cvRev=0;S.version++;S.previewVersion++;S.dirty=false;S.status=j.draft?'Rascunho carregado':'Publicado carregado';S.tab='comp';S.addTo=S.addPos=null;closeMenu();render(true);preview();recover();if(window.__acView)window.__acView('center');setTimeout(fitIfNeeded,80)}).catch(function(e){toast(e.message,1)})}
function fromPreset(key){return api('/presets','POST',{key:key}).then(function(r){return loadList().then(function(){return open(r.id)})}).catch(function(e){toast(e.message,1)})}
/* ---------- UI ---------- */
function top_(){var s=$('#st');if(!s)return;s.replaceChildren(S.status);if(/^Não salvo/.test(S.status))s.append(/sess|nonce|cookie|401|403/i.test(S.status)?h('a',{href:location.href,target:'_blank',rel:'noopener'},'Entrar novamente'):'',btn('Tentar novamente',function(){save().catch(function(){})}))}
function btn(label,fn,cls,title){return h('button',{type:'button',class:cls||'',title:title||'',onclick:fn},label)}
function render(full){setTimeout(function(){applyZoom();selBar()},0);var app=$('#app');if(!app)return;var keep=document.activeElement&&document.activeElement.dataset&&document.activeElement.dataset.keep;
 if(!full&&$('#insp')){var ins=$('#insp');ins.replaceChildren.apply(ins,inspector());var tr=$('#side');if(tr)tr.replaceChildren.apply(tr,side());return}
 var f=$('#cv'),old=f&&f.srcdoc;app.replaceChildren.apply(app,toolbar().filter(Boolean).concat([h('div',{class:'cols'+(S.cur?'':' nodoc')},h('aside',{class:'left'},h('nav',{class:'tabs'},[['comp','Elementos'],['tree','Camadas'],['tpl','Modelos'],['glob','Global']].map(function(t){return btn(t[1],function(){S.tab=t[0];render(true)},S.tab===t[0]?'on':'')}),btn('Editar',function(){window.__acView&&window.__acView('right')},'mid')),h('div',{id:'side'},side())),
  h('section',{class:'center'},S.cur?[h('div',{class:'stage'},h('iframe',{id:'cv',title:'Canvas de edição',style:'width:'+W[S.dev],sandbox:'allow-scripts allow-same-origin'}),S.html==null&&!S.prevErr?skel(7,'Carregando a prévia'):null)]:start()),
  h('aside',{class:'right',id:'insp'},inspector()))]));
 var nf=$('#cv');if(nf&&S.html!=null)frame();top_()}
function sideBy(d){setSide(parseInt(getComputedStyle(document.documentElement).getPropertyValue('--lw')||280,10)+d)}
function setSide(w,k){k=k||'lw';var v=Math.max(240,Math.min(420,w));document.documentElement.style.setProperty('--'+k,v+'px');try{localStorage.setItem('acW:'+k,v)}catch(e){}applyZoom()}
function sideBy2(k,d){setSide(parseInt(getComputedStyle(document.documentElement).getPropertyValue('--'+k)||300,10)+d,k)}
try{['lw','rw'].forEach(function(k){var v=+localStorage.getItem('acW:'+k);if(v)document.documentElement.style.setProperty('--'+k,Math.max(240,Math.min(420,v))+'px')})}catch(e){}
function saveSection(id){var s=find(id);if(!s||!s.p)return;var name=(prompt('Nome da seção reutilizável')||'').trim();if(!name)return;
 api('/layouts','POST',{title:name,kind:'section'}).then(function(r){return api('/layouts/'+r.id,'PUT',{document:{schema:1,kind:'section',root:{id:uid(),type:'container',props:{},children:[clone(s.n)]}}})}).then(loadList).then(function(){render(true);toast('Seção salva. Ela aparece em Elementos › Seções salvas.')}).catch(function(e){toast(e.message,1)})}
function insertSection(id){if(!S.cur){toast('Abra um modelo primeiro.',1);return}api('/layouts/'+id).then(function(j){var d=j.draft||j.live,kids=d&&d.root&&d.root.children||[];if(!kids.length){toast('Esta seção está vazia.',1);return}
 commit(function(){kids.forEach(function(k){var c=clone(k);walk(c,function(n){n.id=uid()});var t=S.sel&&find(S.sel)||{n:S.doc.root};if(!place(c,t.n.id,S.comps[t.n.type]&&S.comps[t.n.type].children?'inside':'after'))(S.doc.root.children=S.doc.root.children||[]).push(c);S.sel=c.id})})}).catch(function(e){toast(e.message,1)})}
/* Miniaturas e textos de apoio. A lista vem do registro; metadados do componente (icon, description, example) têm prioridade. */
var SYN={container:'bloco secao caixa',columns:'colunas lado a lado',grid:'grade',heading:'titulo cabecalho h1',text:'texto paragrafo',image:'imagem foto figura',button:'botao link cta',spacer:'espaco respiro',divider:'divisor linha separador',list:'lista itens topicos',video:'video youtube vimeo filme',gallery:'galeria fotos mosaico','product-grid':'produtos vitrine grade','product-showcase':'produtos vitrine filtros categoria',look:'kit conjunto combo'};
function plain(x){return String(x).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')}
var ICON={columns:'M4 4h16v16H4zM12 4v16',divider:'M3 12h18M8 6h8M8 18h8',list:'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',video:'M3 5h18v14H3zM10 9l5 3-5 3z',gallery:'M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 17l3-3 5 5v2h-8z',container:'M4 4h3M10 4h4M17 4h3v3M20 10v4M20 17v3h-3M14 20h-4M7 20H4v-3M4 14v-4M4 7V4',grid:'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',heading:'M3 5v14M11 5v14M3 12h8M16 10l3-2v11',text:'M4 6h16M4 11h16M4 16h10',image:'M4 4h16v16H4zM4 16l5-5 4 4 3-3 4 4M9 8.5h.01',button:'M5 8h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2z',spacer:'M4 4h16M4 20h16M12 8v8M9 11l3-3 3 3M9 13l3 3 3-3',
 menu:'M4 7h16M4 12h16M4 17h16',search:'M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13zM20 20l-4.8-4.8',wishlist:'M12 20s-8-5-8-11a4 4 0 0 1 8-1 4 4 0 0 1 8 1c0 6-8 11-8 11z',account:'M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM5 21a7 7 0 0 1 14 0',coupon:'M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4zM14 7v10',whatsapp:'M4 20l1.5-4.5A8 8 0 1 1 9 19z',hours:'M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zM12 8v4l3 2',locations:'M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12zM12 7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
 layout:'M4 4h16v16H4zM4 9h16M10 9v11',content:'M6 3h9l4 4v14H6zM9 12h7M9 16h7',commerce:'M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0',navigation:'M4 6h16M4 12h10M4 18h16',template:'M4 4h16v6H4zM4 14h16v6H4z'};
/* Miniaturas 100x60: r=moldura, f=preenchido, l=linha, d=ponto, s=estrela. Sem imagens externas. */
var card3=function(){var o=[];[3,36,69].forEach(function(x){o.push(['r',x,4,28,46],['f',x+4,8,20,24],['l',x+4,39,x+22,39],['l',x+4,44,x+16,44])});return o};
var MINI={'product-grid':card3(),'product-showcase':[['f',3,2,18,7],['f',24,2,18,7]].concat([3,36,69].reduce(function(o,x){return o.concat([['r',x,13,28,44],['f',x+4,17,20,22],['l',x+4,46,x+22,46],['l',x+4,51,x+16,51]])},[])),'product-carousel':card3().concat([['d',44,56],['d',50,56],['d',56,56]]),
 look:[['f',6,6,42,48],['r',54,6,42,22],['f',58,10,14,14],['l',77,14,92,14],['l',77,20,87,20],['r',54,32,42,22],['f',58,36,14,14],['l',77,40,92,40],['l',77,46,87,46]],
 reviews:[['r',6,4,88,52],['s',26,17],['s',38,17],['s',50,17],['s',62,17],['s',74,17],['l',18,33,82,33],['l',18,40,76,40],['l',18,47,60,47]],
 banner:[['f',3,10,94,40],['l',12,22,54,22],['l',12,30,40,30],['r',12,36,24,8]],hero:[['f',3,3,94,54],['l',26,20,74,20],['l',34,28,66,28],['r',38,36,24,10]],
 'product-card':[['r',30,2,40,56],['f',35,7,30,30],['l',35,45,63,45],['l',35,51,52,51]],'category-tiles':[['f',3,8,28,44],['f',36,8,28,44],['f',69,8,28,44]],campaigns:[['r',8,8,84,36],['l',18,22,62,22],['l',18,30,46,30],['d',42,52],['d',50,52],['d',58,52]]};
var HELP={columns:['Duas a quatro colunas, cada uma com seu conteúdo.','Foto de um lado, texto do outro.'],divider:['Linha que separa assuntos.'],list:['Itens com marcador, número ou visto.','Vantagens da loja.'],video:['Vídeo do YouTube, Vimeo ou arquivo MP4.'],gallery:['Várias fotos em mosaico.','Bastidores da coleção.'],container:['Agrupa outros widgets.','Duas colunas: coloque dois blocos e escolha “Lado a lado”.'],grid:['Distribui itens em colunas iguais.','Três vantagens lado a lado.'],heading:['Título de página ou seção.','“Novidades da semana”.'],text:['Parágrafos com negrito e links.','Explicar a política de troca.'],image:['Foto da biblioteca.','Foto de campanha com texto por cima.'],button:['Chamada que leva a um link.','“Ver ofertas”.'],spacer:['Respiro vertical entre blocos.'],
 'product-grid':['Produtos em colunas, com preço e estoque reais.','Coleção “Look da semana”.'],'product-carousel':['Produtos que deslizam para o lado.','Mais vendidos na página inicial.'],look:['Conjunto de produtos para comprar junto.','Camisa, calça e tênis.'],banner:['Faixa promocional com imagem e botão.','Campanha de fim de ano.'],hero:['Destaque grande do topo da página.'],reviews:['Avaliações de clientes.'],newsletter:['Captura de e-mail com consentimento.'],whatsapp:['Botão de conversa no WhatsApp.']};
var CATHELP={layout:'Organiza a estrutura da página.',content:'Mostra conteúdo editorial.',commerce:'Usa os dados reais da loja.',navigation:'Ajuda o cliente a navegar.',template:'Conteúdo que vem da própria página.'};
var NS='http://www.w3.org/2000/svg';
function svg(tag,attrs){var e=document.createElementNS(NS,tag);for(var a in attrs)e.setAttribute(a,attrs[a]);return e}
function thumb(k,c){var m=MINI[k],s=svg('svg',{viewBox:m?'0 0 100 60':'0 0 24 24','aria-hidden':'true',class:m?'mini':'ico'});
 if(!m){s.append(svg('path',{d:ICON[c.icon]||ICON[k]||ICON[c.category]||ICON.content}));return s}
 m.forEach(function(x){s.append(x[0]==='l'?svg('path',{d:'M'+x[1]+' '+x[2]+'H'+x[3]}):x[0]==='d'?svg('circle',{cx:x[1],cy:x[2],r:1.6,class:'fill'}):x[0]==='s'?svg('path',{d:'M'+x[1]+' '+(x[2]-6)+'l1.8 3.9 4.2.5-3.1 2.9.8 4.2-3.7-2.1-3.7 2.1.8-4.2-3.1-2.9 4.2-.5z',class:'star'}):svg('rect',{x:x[1],y:x[2],width:x[3],height:x[4],rx:3,class:x[0]==='f'?'fill':''}))});return s}
var TIP=null;
function hideTip(){if(TIP){TIP.remove();TIP=null}}
function showTip(k,at){hideTip();var c=S.comps[k],help=HELP[k]||[],text=c.description||help[0]||CATHELP[c.category]||'',ex=c.example||help[1];
 TIP=h('div',{class:'tip',role:'tooltip',id:'comp-tip'},h('strong',{},c.label),text?h('span',{},text):null,ex?h('em',{},'Exemplo: '+ex):null,c.container?h('em',{},'Aceita outros widgets dentro.'):null);document.body.append(TIP);
 var r=at.getBoundingClientRect(),w=Math.min(240,innerWidth-16);TIP.style.width=w+'px';TIP.style.left=Math.max(8,Math.min(innerWidth-w-8,r.right+8))+'px';TIP.style.top=Math.max(8,Math.min(innerHeight-TIP.offsetHeight-8,r.top))+'px'}
document.addEventListener('keydown',function(e){if(e.key==='Escape'){hideTip()}});
document.addEventListener('pointerdown',function(e){if(TIP&&!(e.target.closest&&e.target.closest('.tile')))hideTip()});
function tile(k){var c=S.comps[k];
 var b=h('button',{type:'button',draggable:'true','aria-describedby':'comp-tip',ondragstart:function(e){startDrag(e,'new:'+k,c.label)},onclick:function(){hideTip();S.cur?addSel(k):toast('Abra um modelo primeiro.',1)},onmouseenter:function(){showTip(k,b)},onmouseleave:hideTip,onfocus:function(){showTip(k,b)},onblur:hideTip,oncontextmenu:function(e){e.preventDefault();showTip(k,b)}},thumb(k,c),h('span',{},c.label));
 var info=h('button',{type:'button',class:'tile-info','aria-label':'Sobre: '+c.label,onclick:function(){showTip(k,info)}},'?');
 return h('div',{class:'tile'+(MINI[k]?' big':'')},b,info)}
function addBanner(){var t=S.addTo&&find(S.addTo);if(!t){S.addTo=null;return null}
 return h('p',{class:'addto',role:'status'},'Inserindo '+({before:'antes de',after:'depois de'}[S.addPos]||'dentro de')+': '+S.comps[t.n.type].label+' · '+t.n.id.slice(-4),btn('Cancelar',function(){S.addTo=S.addPos=null;render(true)}))}
/* ---------- comandos do menu de contexto (os mesmos da barra e do inspetor) ---------- */
function nodeName(n){return (n.meta&&n.meta.name)||(n.props&&n.props.label)||S.comps[n.type].label}
function setMeta(n,k,v){commit(function(){var m=Object.assign({},n.meta);if(v)m[k]=v;else delete m[k];if(Object.keys(m).length)n.meta=m;else delete n.meta})}
function locked(id){var s=find(id);while(s){if(s.n.meta&&s.n.meta.locked)return true;s=s.p&&find(s.p.id)}return false}
function blocked(id){if(!locked(id))return false;toast('Bloco bloqueado. Desbloqueie no menu para alterar.',1);return true}
function addAt(id,pos){S.addTo=id;S.addPos=pos==='inside'?null:pos;S.sel=id;S.tab='comp';render(true);if(window.__acView)window.__acView('left')}
function pickNode(id){S.sel=id;render(false);var f=$('#cv');f&&f.contentWindow.postMessage({ac:'sel',id:id},'*')}
function stored(k,v){try{if(v===undefined)return JSON.parse(sessionStorage.getItem(k));sessionStorage.setItem(k,JSON.stringify(v))}catch(e){}return v}
function styleOf(n){var out={props:{},responsive:{}};Object.keys(n.props||{}).forEach(function(k){if(k.indexOf('st_')===0)out.props[k]=n.props[k]});['tablet','mobile'].forEach(function(bp){var r=(n.responsive||{})[bp]||{};Object.keys(r).forEach(function(k){if(k.indexOf('st_')===0){out.responsive[bp]=out.responsive[bp]||{};out.responsive[bp][k]=r[k]}})});return out}
function pasteStyle(id){var st=stored('acStyle'),s=find(id);if(!st||!s)return;var ok=S.comps[s.n.type].props;commit(function(){var n=s.n;Object.keys(n.props).forEach(function(k){if(k.indexOf('st_')===0)delete n.props[k]});Object.keys(st.props).forEach(function(k){if(ok[k])n.props[k]=st.props[k]});
 ['tablet','mobile'].forEach(function(bp){var r=Object.assign({},(n.responsive||{})[bp]);Object.keys(r).forEach(function(k){if(k.indexOf('st_')===0)delete r[k]});Object.keys((st.responsive||{})[bp]||{}).forEach(function(k){if(ok[k])r[k]=st.responsive[bp][k]});if(Object.keys(r).length){n.responsive=n.responsive||{};n.responsive[bp]=r}else if(n.responsive)delete n.responsive[bp]})})}
function paste(id){var c=stored('acNode'),s=find(id);if(!c||!s||!S.comps[c.type])return;var n=clone(c);walk(n,function(x){x.id=uid()});var pos=destination(n,id,'inside')&&S.comps[s.n.type].container?'inside':'after';if(!destination(n,id,pos)){toast('Não é possível colar aqui.',1);return}commit(function(){place(n,id,pos);S.sel=n.id})}
var MENU=null;
var MI=[['Editar','M4 20h4L19 9l-4-4L4 16z'],['Inserir','M12 5v14M5 12h14'],['Duplicar','M8 8h12v12H8zM4 16V4h12'],['Copiar','M9 4h6v3H9zM7 5H5v16h14V5h-2'],['Colar','M9 4h6v3H9zM7 5H5v16h14V5h-2M9 13h6'],['Mover','M12 3v18M3 12h18M9 6l3-3 3 3M9 18l3 3 3-3'],['Selecionar','M4 8l8-4 8 4-8 4zM4 13l8 4 8-4'],['Renomear','M4 7V5h16v2M12 5v14M9 19h6'],['Ocultar','M3 3l18 18M10 6c7-1 12 6 12 6a18 18 0 0 1-3 3M6 8a17 17 0 0 0-4 4s4 7 10 7c1 0 3-.5 4-1'],['Mostrar','M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z'],['Salvar','M5 4h11l3 3v13H5zM8 4v5h7M8 20v-6h8v6'],['Desfazer','M9 7L4 12l5 5M4 12h11a5 5 0 0 1 0 10'],['Refazer','M15 7l5 5-5 5M20 12H9a5 5 0 0 0 0 10'],['Excluir','M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13']];
function menuIcon(label){var m=MI.filter(function(x){return label.indexOf(x[0])===0})[0],s=document.createElementNS(NS,'svg'),p=document.createElementNS(NS,'path');s.setAttribute('viewBox','0 0 24 24');s.setAttribute('aria-hidden','true');p.setAttribute('d',m?m[1]:'');s.append(p);return s}
function closeMenu(){if(MENU){MENU.remove();MENU=null}}
function actions(id){var s=find(id),n=s.n,p=s.p,c=S.comps[n.type],i=p?p.children.indexOf(n):0,dk={desktop:'d',tablet:'t',mobile:'m'}[S.dev],hide='st_hide_'+dk,hidden=n.props[hide]==='1';
 return [['Editar '+(c.container?'bloco':'widget'),function(){pickNode(id);S.itab='content';render(false);if(window.__acView)window.__acView('right')}],
  c.container&&['Inserir widget',function(){addAt(id,'inside')}],c.container&&S.comps.container&&['Inserir contêiner',function(){var x=newNode('container');if(!destination(x,id,'inside'))return;commit(function(){place(x,id,'inside');S.sel=x.id})}],p&&['Inserir acima',function(){addAt(id,'before')}],p&&['Inserir abaixo',function(){addAt(id,'after')}],
  p&&['Duplicar',function(){dup(id)}],p&&['Copiar',function(){stored('acNode',n);toast('Copiado.')}],stored('acNode')&&['Colar',function(){paste(id)}],
  c.props.st_pt&&['Copiar estilo',function(){stored('acStyle',styleOf(n));toast('Estilo copiado.')}],stored('acStyle')&&c.props.st_pt&&['Colar estilo',function(){pasteStyle(id)}],
  p&&i>0&&['Mover para cima',function(){mv(id,-1)}],p&&i<p.children.length-1&&['Mover para baixo',function(){mv(id,1)}],
  p&&['Mover para…',function(){pickNode(id);S.itab='layout';render(false);if(window.__acView)window.__acView('right');setTimeout(function(){var m=$('#insp [aria-label="Mover para dentro de"]');m&&m.focus()},0)}],
  p&&['Selecionar o bloco pai',function(){pickNode(p.id)}],n.children&&n.children.length&&['Selecionar o primeiro filho',function(){pickNode(n.children[0].id)}],
  ['Renomear',function(){var v=prompt('Nome do bloco',(n.meta&&n.meta.name)||'');if(v!==null)setMeta(n,'name',v.trim().slice(0,80))}],p&&[(n.meta&&n.meta.locked?'Desbloquear':'Bloquear'),function(){setMeta(n,'locked',!(n.meta&&n.meta.locked))}],
  c.props[hide]&&[(hidden?'Mostrar':'Ocultar')+' no '+({desktop:'computador',tablet:'tablet',mobile:'celular'}[S.dev]),function(){commit(function(){if(hidden)delete n.props[hide];else n.props[hide]='1'})}],
  p&&['Salvar como seção',function(){saveSection(id)}],S.hist.length&&['Desfazer',undo],S.fut.length&&['Refazer',redo],p&&['Excluir',function(){del(id)},'dng']].filter(Boolean)}
function ctxMenu(id,x,y){closeMenu();hideTip();if(!find(id))return;
 MENU=h('div',{class:'ctx',role:'menu','aria-label':'Ações do bloco'},h('div',{class:'ctxhead'},h('strong',{},nodeName(find(id).n)),h('button',{type:'button','aria-label':'Fechar menu',onclick:closeMenu},'✕')),actions(id).map(function(a){return h('button',{type:'button',role:'menuitem',class:a[2]||'',onclick:function(){closeMenu();a[1]()}},menuIcon(a[0]),a[0])}));
 menuKeys();
 document.body.append(MENU);if(!matchMedia('(max-width:700px)').matches){MENU.style.left=Math.max(8,Math.min(x,innerWidth-MENU.offsetWidth-8))+'px';MENU.style.top=Math.max(8,Math.min(y,innerHeight-MENU.offsetHeight-8))+'px'}
 var first=MENU.querySelector('[role=menuitem]');first&&first.focus()}
document.addEventListener('pointerdown',function(e){if(MENU&&!MENU.contains(e.target))closeMenu()},true);
function selBar(){var old=$('.selbar');old&&old.remove();var s=S.sel&&find(S.sel);if(!s||!S.cur)return;
 document.body.append(h('div',{class:'selbar'},h('span',{},nodeName(s.n)),btn('Editar',function(){if(window.__acView)window.__acView('right')}),btn('+',function(){addAt(s.n.id,S.comps[s.n.type].container?'inside':'after')}),h('button',{type:'button','aria-label':'Mais ações',onclick:function(e){var r=e.currentTarget.getBoundingClientRect();ctxMenu(s.n.id,r.left,r.bottom)}},'⋯')))}
/* ---------- zoom do canvas: só a visualização; o iframe mantém a largura real do dispositivo ---------- */
function setZoom(z){S.zoom=Math.min(2,Math.max(.25,Math.round(z*100)/100));applyZoom()}
function applyZoom(){var f=$('#cv'),stage=f&&f.parentElement,c=$('.center');if(!f)return;var z=S.zoom||1,base=Math.max(360,(c.clientHeight||innerHeight-110)-24);
 f.style.transformOrigin='0 0';f.style.transform=z===1?'':'scale('+z+')';f.style.height=Math.round(base/z)+'px';stage.style.width=Math.round(parseInt(W[S.dev],10)*z)+'px';stage.style.height=base+'px';try{f.contentWindow.postMessage({ac:'zoom',z:z},'*')}catch(e){}var l=$('#zv');if(l)l.textContent=Math.round(z*100)+'%';var r=$('#zr');if(r)r.value=Math.round(z*100)}
function fit(whole){var f=$('#cv'),c=$('.center');if(!f)return;var z=(c.clientWidth-28)/parseInt(W[S.dev],10);if(whole){var h_=f.contentDocument&&f.contentDocument.body.scrollHeight;if(h_)z=Math.min(z,(c.clientHeight-24)/h_)}setZoom(z)}
/* Em telas estreitas o canvas abre ajustado; a escala nunca muda a largura real do dispositivo. */
function fitIfNeeded(){var f=$('#cv'),c=$('.center');if(f&&c&&c.clientWidth&&parseInt(W[S.dev],10)>c.clientWidth)fit(false);else setZoom(1)}
addEventListener('resize',function(){applyZoom()});
/* ---------- recuperação de rascunho não enviado ---------- */
/* Sessão expirada: guarda o rascunho neste navegador e oferece caminho de volta (recover() o restaura ao reabrir). */
function expired(){if(document.getElementById('ac-exp'))return;try{backup()}catch(e){}var d=h('dialog',{id:'ac-exp',class:'dlg','aria-labelledby':'ac-exp-t'});
 d.append(h('h3',{id:'ac-exp-t'},'Sua sessão expirou'),h('p',{},'Suas alterações não salvas ficaram guardadas neste navegador. Entre de novo e volte ao Studio: vamos oferecer a recuperação.'),
  h('a',{class:'btn',href:'/wp-login.php?redirect_to='+encodeURIComponent(location.href),target:'_blank',rel:'noopener'},'Entrar novamente'),btn('Já entrei, recarregar',function(){location.reload()}));
 document.body.append(d);d.showModal()}
function backup(){try{if(S.cur&&S.dirty)localStorage.setItem('acDraft:'+S.cur.id,JSON.stringify({at:Date.now(),rev:SERVER_REVISIONS[S.cur.id]||'',doc:S.doc}))}catch(e){}}
function forget(id){try{localStorage.removeItem('acDraft:'+id)}catch(e){}}
function recover(){var id=S.cur.id,b;try{b=JSON.parse(localStorage.getItem('acDraft:'+id))}catch(e){}if(!b||!b.doc)return;if(JSON.stringify(b.doc)===JSON.stringify(S.doc)){forget(id);return}
 if(confirm('Há mudanças deste modelo que não chegaram ao servidor ('+new Date(b.at).toLocaleString('pt-BR')+'). Recuperar?'+(b.rev&&b.rev!==SERVER_REVISIONS[id]?'\nAtenção: o modelo mudou no servidor depois disso.':''))){S.hist=[S.doc];S.doc=b.doc;changed()}else forget(id)}
function savedSections(){var l=S.layouts.filter(function(x){return x.kind==='section'&&(!S.cur||x.id!==S.cur.id)&&(!S.q||x.title.toLowerCase().indexOf(S.q.toLowerCase())>-1)});
 return l.length?h('div',{},h('h4',{},'Seções salvas'),h('div',{class:'lib'},l.map(function(x){return h('button',{type:'button',title:'Inserir uma cópia',onclick:function(){insertSection(x.id)}},x.title)}))):null}
function audit(){var f=$('#cv'),doc=f&&f.contentDocument;if(!doc||!doc.body){toast('Aguarde o canvas carregar.',1);return}
 var out=[],all=function(q){return [].slice.call(doc.body.querySelectorAll(q))},name=function(e){return (e.getAttribute('aria-label')||e.getAttribute('title')||e.textContent||'').trim()||[].some.call(e.querySelectorAll('img[alt],svg[aria-label]'),function(i){return (i.getAttribute('alt')||i.getAttribute('aria-label')||'').trim()})};
 var add=function(n,t){if(n)out.push(t.replace('#',n))};
 add(all('img:not([alt])').length,'Acessibilidade: # imagem(ns) sem texto alternativo.');
 add(all('a[href],button').filter(function(e){return !name(e)}).length,'Acessibilidade: # link(s) ou botão(ões) sem nome.');
 add(all('input:not([type=hidden]),select,textarea').filter(function(e){return !(e.labels&&e.labels.length)&&!e.getAttribute('aria-label')&&!e.getAttribute('aria-labelledby')}).length,'Acessibilidade: # campo(s) sem rótulo.');
 var hs=all('h1,h2,h3,h4,h5,h6').map(function(e){return +e.tagName[1]}),skip=0;hs.forEach(function(v,i){if(i&&v>hs[i-1]+1)skip++});add(skip,'Acessibilidade: # salto(s) de nível nos títulos.');
 if(S.cur.kind==='page'&&hs.filter(function(v){return v===1}).length!==1)out.push('SEO: a página deve ter exatamente um título principal (H1).');
 add(all('img').slice(2).filter(function(i){return i.getAttribute('loading')!=='lazy'}).length,'Desempenho: # imagem(ns) abaixo do topo sem carregamento adiado.');
 add(all('img:not([width]),img:not([height])').length,'Desempenho: # imagem(ns) sem largura e altura (a tela pode saltar).');
 var size=all('*').length;if(size>1500)out.push('Desempenho: '+size+' elementos na página; o recomendado é até 1500.');
 var d=h('dialog',{class:'dlg'},h('h3',{},'Verificação do modelo'),out.length?h('ul',{},out.map(function(t){return h('li',{},t)})):h('p',{},'Nenhum problema encontrado nas verificações automáticas.'),h('p',{class:'mut'},size+' elementos · '+all('img').length+' imagens. Contraste, teclado e velocidade real precisam de teste manual.'),btn('Fechar',function(){d.close()}));document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
/* ---------- casca (Blueprint Studio p. 6, 9, 25): ícones, um seletor de zoom e menus para o resto ---------- */
var UI={more:'M5 12h.01M12 12h.01M19 12h.01',undo:'M9 7L4 12l5 5M4 12h11a5 5 0 0 1 0 10h-2',redo:'M15 7l5 5-5 5M20 12H9a5 5 0 0 0 0 10h2',desktop:'M3 5h18v11H3zM9 20h6M12 16v4',tablet:'M6 3h12v18H6zM11 18h2',mobile:'M8 3h8v18H8zM11 18h2',chev:'M6 9l6 6 6-6',back:'M15 5l-7 7 7 7',left:'M4 4h16v16H4zM9 4v16',right:'M4 4h16v16H4zM15 4v16',x:'M6 6l12 12M18 6L6 18'};
var DEVN={desktop:'Computador',tablet:'Tablet',mobile:'Celular'};
function ico(n){var e=svg('svg',{viewBox:'0 0 24 24','aria-hidden':'true',class:'ui'});e.append(svg('path',{d:UI[n]}));return e}
function ib(name,label,fn,attrs){return h('button',Object.assign({type:'button',class:'ib','aria-label':label,title:label,onclick:fn},attrs||{}),ico(name))}
function popMenu(title,items,anchor,extra){closeMenu();hideTip();
 MENU=h('div',{class:'ctx',role:'menu','aria-label':title},h('div',{class:'ctxhead'},h('strong',{},title),ib('x','Fechar menu',closeMenu)),extra||null,items.filter(Boolean).map(function(a){return h('button',{type:'button',role:'menuitem',class:a[2]||'',onclick:function(){closeMenu();a[1]()}},a[0])}));
 menuKeys();document.body.append(MENU);if(!matchMedia('(max-width:700px)').matches){var r=anchor.getBoundingClientRect();MENU.style.left=Math.max(8,Math.min(r.right-MENU.offsetWidth,innerWidth-MENU.offsetWidth-8))+'px';MENU.style.top=Math.max(8,Math.min(r.bottom+4,innerHeight-MENU.offsetHeight-8))+'px'}
 var first=MENU.querySelector('[role=menuitem]');first&&first.focus()}
function menuKeys(){var back=document.activeElement;MENU.addEventListener('keydown',function(e){var l=[].slice.call(MENU.querySelectorAll('[role=menuitem]')),i=l.indexOf(document.activeElement);if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();l[(i+(e.key==='ArrowDown'?1:l.length-1))%l.length].focus()}if(e.key==='Escape'||(e.key==='Tab'&&!e.target.matches('input'))){e.preventDefault();closeMenu();back&&back.isConnected&&back.focus()}})}
function toggleTheme(){var t=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=t;try{localStorage.setItem('archpanel-theme',t)}catch(e){}}
function toggleSide(side){document.body.classList.toggle('no'+side);setTimeout(applyZoom,50)}
function focusMode(){var on=document.body.classList.toggle('focusmode');if(on&&document.documentElement.requestFullscreen)document.documentElement.requestFullscreen().catch(function(){});else if(!on&&document.fullscreenElement)document.exitFullscreen();render(true);setTimeout(applyZoom,200)}
function goDocs(){save().then(function(){S.cur=null;S.doc=null;S.sel=null;S.html=null;S.status='';render(true)}).catch(function(){})}
function goTab(t){S.tab=t;render(true);if(window.__acView)window.__acView(t==='tree'?'layers':'left')}
function mainMenu(e){var c=S.cur;popMenu('Mais ações',[c&&['Prévia',openPreview],c&&['Publicar…',pub],c&&['Salvar rascunho',function(){save().catch(function(){})}],c&&['Histórico de publicações',revDialog],c&&['Verificar acessibilidade e SEO',audit],c&&['Exportar modelo',expo],c&&['Trocar de documento',goDocs],['Modelos',function(){goTab('tpl')}],['Estilos globais da loja',function(){goTab('glob')}],c&&innerWidth>=1280&&['Biblioteca mais larga',function(){sideBy(60)}],c&&innerWidth>=1280&&['Biblioteca mais estreita',function(){sideBy(-60)}],c&&innerWidth>=1280&&['Inspetor mais largo',function(){sideBy2('rw',60)}],c&&innerWidth>=1280&&['Inspetor mais estreito',function(){sideBy2('rw',-60)}],['Tema claro ou escuro',toggleTheme],['Voltar ao ArchPanel',function(){location.href=B.home}]],e.currentTarget)}
function deviceMenu(e){popMenu('Visualizar como',Object.keys(DEVN).map(function(d){return [DEVN[d],function(){setDevice(d)}]}),e.currentTarget)}
function setDevice(d){S.dev=d;render(true);setTimeout(fitIfNeeded,60)}
function zoomMenu(e){var z=Math.round((S.zoom||1)*100);
 popMenu('Zoom do canvas',[['Diminuir zoom',function(){setZoom((S.zoom||1)-.25)}],['Aumentar zoom',function(){setZoom((S.zoom||1)+.25)}],['50%',function(){setZoom(.5)}],['100%',function(){setZoom(1)}],['150%',function(){setZoom(1.5)}],['Ajustar à largura',function(){fit(false)}],['Ajustar à tela',function(){fit(true)}],['Tela cheia',focusMode]],e.currentTarget,
  h('input',{type:'range',id:'zr',min:25,max:200,step:5,value:z,'aria-label':'Zoom',oninput:function(x){setZoom(x.target.value/100)}}))}
function openPreview(){if(S.html==null){toast('Aguarde o canvas carregar.',1);return}
 var fr=h('iframe',{title:'Prévia do rascunho',sandbox:'',style:'width:'+W[S.dev]}),d=h('dialog',{class:'pv','aria-label':'Prévia do rascunho'},h('div',{class:'pvbar'},h('strong',{},'Prévia · '+DEVN[S.dev]),h('span',{class:'mut'},'Rascunho, sem publicar'),btn('Voltar ao editor',function(){d.close()},'pri')),h('div',{class:'pvstage'},fr));
 fr.srcdoc='<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+S.head+'</head><body class="archcore">'+S.html+'</body></html>';
 document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
function toolbar(){var c=S.cur;return [h('header',{class:'bar'},h('a',{class:'brand',href:B.home,title:'Voltar ao ArchPanel','aria-label':'Voltar ao ArchPanel'},h('b',{'aria-hidden':'true'},'A')),
  h('div',{class:'who'},h('strong',{},'ArchCore Studio'),h('span',{class:'ttl'},c?c.title+' · '+kindLabel(c.kind):'Mundo Masculino')),
  h('span',{id:'st',class:'st','aria-live':'polite'},S.status),
  c&&btn('Prévia',openPreview,'wide'),c&&btn('Publicar',pub,'pri wide'),ib('more','Menu do documento',mainMenu)),
 c?h('div',{class:'tools',role:'toolbar','aria-label':'Ferramentas do canvas'},
  h('div',{class:'grp'},ib('undo','Desfazer',undo,{disabled:!S.hist.length}),ib('redo','Refazer',redo,{disabled:!S.fut.length}),ib('left','Mostrar ou ocultar a biblioteca',function(){toggleSide('left')},{class:'ib only-wide'})),
  h('div',{class:'grp devs'},Object.keys(DEVN).map(function(d){return ib(d,DEVN[d],function(){setDevice(d)},{class:'ib wide','aria-pressed':String(S.dev===d)})}),
   h('button',{type:'button',class:'dd compact','aria-label':'Dispositivo: '+DEVN[S.dev],'aria-haspopup':'menu',onclick:deviceMenu},ico(S.dev),h('span',{},DEVN[S.dev]),ico('chev'))),
  h('div',{class:'grp'},ib('right','Mostrar ou ocultar o inspetor',function(){toggleSide('right')},{class:'ib only-wide'}),
   h('button',{type:'button',class:'dd','aria-label':'Zoom do canvas','aria-haspopup':'menu',onclick:zoomMenu},h('output',{id:'zv'},Math.round((S.zoom||1)*100)+'%'),ico('chev')),
   btn('Ajustar',function(){fit(false)},'wide'),document.body.classList.contains('focusmode')?btn('Sair do foco',focusMode,'pri'):null)):null]}
function side(){return [{comp:comps,tree:tree,tpl:tpl,glob:glob}[S.tab]()]}
function comps(){var q=plain(S.q),cats={};Object.keys(S.comps).forEach(function(k){var c=S.comps[k];if(q&&plain(c.label+' '+(c.description||'')+' '+(c.keywords||'')+' '+(SYN[k]||'')+' '+k).indexOf(q)<0)return;(cats[c.category]=cats[c.category]||[]).push(k)});
 var L={layout:'Layout',basic:'Elementos básicos',shop:'Componentes comerciais',content:'Conteúdo',commerce:'Loja',navigation:'Navegação',template:'Modelo'};
 var BASIC=['heading','text','image','button','video','gallery','list','divider','spacer'],g={layout:[],basic:[],shop:[],content:[],commerce:[],navigation:[],template:[]};
 Object.keys(cats).forEach(function(cat){cats[cat].forEach(function(k){var to=BASIC.indexOf(k)>-1?'basic':MINI[k]?'shop':cat;(g[to]=g[to]||[]).push(k)})});
 cats={};Object.keys(g).forEach(function(x){if(g[x].length)cats[x]=g[x]});
 return h('div',{class:S.list?'aslist':''},addBanner(),h('div',{class:'libhead'},h('strong',{},'Elementos'),h('button',{type:'button','aria-pressed':String(!S.list),'aria-label':'Ver em grade',onclick:function(){S.list=false;render(true)}},'▦'),h('button',{type:'button','aria-pressed':String(!!S.list),'aria-label':'Ver em lista',onclick:function(){S.list=true;render(true)}},'☰')),h('input',{type:'search',placeholder:'Pesquisar componentes…','aria-label':'Buscar elemento',value:S.q,'data-keep':1,oninput:function(e){S.q=e.target.value;var p=$('#side');p.replaceChildren(comps());var i=$('#side input[type=search]');i.focus();i.setSelectionRange(S.q.length,S.q.length)}}),
  Object.keys(cats).length?null:h('div',{class:'noresult'},h('p',{class:'mut'},'Nenhum elemento corresponde à busca.'),btn('Limpar busca',function(){S.q='';render(true)})),
  Object.keys(cats).map(function(cat){return h('div',{},h('h4',{},L[cat]||cat),h('div',{class:'lib tiles'},cats[cat].map(tile)))}),savedSections())}
function tree(){if(!S.doc)return h('p',{class:'mut'},'Nenhum modelo aberto.');var rows=[];
 (function go(n,d){var c=S.comps[n.type]||{label:n.type};rows.push(h('div',{class:'row'+(S.sel===n.id?' on':''),style:'padding-left:'+(8+d*14)+'px',draggable:d>0?'true':'false',tabindex:'0',
  ondragstart:function(e){startDrag(e,'move:'+n.id,c.label)},ondragover:function(e){e.preventDefault()},
  ondrop:function(e){e.preventDefault();var r=e.currentTarget.getBoundingClientRect(),y=(e.clientY-r.top)/r.height;dropAt(n.id,c.container&&y>.3&&y<.7?'inside':y<.5?'before':'after',e.dataTransfer.getData('text/plain'))},
  onclick:function(){S.sel=n.id;render(false);var f=$('#cv');f&&f.contentWindow.postMessage({ac:'sel',id:n.id},'*')},oncontextmenu:function(e){e.preventDefault();ctxMenu(n.id,e.clientX,e.clientY)},onkeydown:function(e){if(e.key==='ContextMenu'||(e.shiftKey&&e.key==='F10')){e.preventDefault();var r=e.currentTarget.getBoundingClientRect();ctxMenu(n.id,r.left+20,r.bottom)}if(e.key==='Enter')e.currentTarget.click();if(e.altKey&&e.key.indexOf('Arrow')===0){e.preventDefault();keyMove(n.id,e.key)}}},
  (n.meta&&n.meta.locked?'🔒 ':'')+(n.when?'◐ ':'')+((n.meta&&n.meta.name)||c.label)+(n.props&&(n.props.text||n.props.title)?' — '+String(n.props.text||n.props.title).slice(0,24):'')));(n.children||[]).forEach(function(k){go(k,d+1)})})(S.doc.root,0);
 return h('div',{class:'tree'},btn('+ Adicionar elemento',function(){addAt(S.sel&&find(S.sel)?S.sel:S.doc.root.id,!S.sel||S.comps[find(S.sel).n.type].container?'inside':'after')},'addel'),rows)}
/* Tela inicial: o que se quer editar aparece direto, sem procurar em abas. */
/* Miniatura esquemática por tipo (não é captura da página real). */
function docThumb(k){var rows={page:['bar','hero','grid'],header:['bar','bar s'],footer:['grid','bar s'],template:['hero s','grid','bar s'],section:['hero','bar s']}[k]||['bar'];return h('span',{class:'th','aria-hidden':'true'},rows.map(function(r){return h('i',{class:r})}))}
function start(){var groups=[['page','Páginas'],['header','Topo da loja'],['footer','Rodapé'],['template','Modelos de produto, categoria e carrinho'],['section','Seções reutilizáveis']],body=h('div',{});
 var IC={page:'desktop',header:'tablet',footer:'tablet',template:'mobile',section:'left'};
 function fill(){var q=(S.dq||'').toLowerCase(),any=false;body.replaceChildren();groups.forEach(function(g){var list=S.layouts.filter(function(l){return l.kind===g[0]&&l.title.toLowerCase().indexOf(q)>-1});if(!list.length)return;any=true;
   body.append(h('section',{},h('h3',{},g[1]),h('div',{class:'cards'},list.map(function(l){return h('button',{type:'button',onclick:function(){open(l.id)}},docThumb(g[0]),h('strong',{},l.title),h('small',{},(l.live?'Publicado':'Rascunho')+(g[0]==='header'||g[0]==='footer'?' · vale para várias páginas':'')))}))))});
  if(!any)body.append(h('p',{class:'mut'},q?'Nenhum documento com esse nome.':'Ainda não há documentos.'),q?btn('Limpar busca',function(){S.dq='';render(true)}):btn('Criar os modelos iniciais da loja',seedAll))}
 fill();
 return h('div',{class:'empty start'},h('div',{class:'startin'},h('h2',{},'O que você quer editar?'),h('p',{class:'mut'},'Escolha uma página, região global ou modelo. Nada muda na loja até publicar.'),
  h('div',{class:'startbar'},h('input',{type:'search',placeholder:'Página, modelo ou região…','aria-label':'Buscar documento',value:S.dq||'',oninput:function(e){S.dq=e.target.value;fill()}}),btn('+ Novo modelo',createTemplate,'pri'),btn('Modelos',function(){goTab('tpl')})),body))}
function tpl(){var kinds=['all','page','template','header','footer','section'],KL={all:'Todos',page:'Páginas',template:'Modelos',header:'Cabeçalho',footer:'Rodapé',section:'Seções'};
 var list=S.layouts.filter(function(l){return S.kindF==='all'||l.kind===S.kindF});
 return h('div',{},S.cur?null:btn('Voltar aos documentos',function(){window.__acView('center')}),btn('Criar modelo vazio',createTemplate),h('div',{class:'chips'},kinds.map(function(k){return btn(KL[k],function(){S.kindF=k;render(false)},S.kindF===k?'on':'')})),
  h('ul',{class:'ls'},list.map(function(l){return h('li',{class:S.cur&&S.cur.id===l.id?'on':''},h('button',{type:'button',class:'nm',onclick:function(){open(l.id)}},l.title,h('small',{},kindLabel(l.kind)+(l.live?' · publicado':' · rascunho'))),
   h('button',{type:'button',title:'Duplicar',onclick:function(){api('/layouts/'+l.id+'/duplicate','POST',{}).then(function(r){return loadList().then(function(){return open(r.id)})}).catch(function(e){toast(e.message,1)})}},'⧉'),
   h('button',{type:'button',title:'Renomear',onclick:function(){var n=prompt('Novo nome',l.title);if(n)api('/layouts/'+l.id+'/meta','POST',{title:n}).then(function(){l.title=n;if(S.cur&&S.cur.id===l.id)S.cur.title=n;render(true)})}},'✎'),
   h('button',{type:'button',title:'Excluir',onclick:function(){if(confirm('Enviar "'+l.title+'" para a lixeira? Páginas que a usam voltam ao Elementor.'))api('/layouts/'+l.id+'/trash','POST',{}).then(function(){if(S.cur&&S.cur.id===l.id){S.cur=null;S.doc=null}return loadList()}).then(function(){render(true)})}},'🗑'))})),
  h('h4',{},'Novo a partir de modelo inicial'),h('div',{class:'lib'},Object.keys(S.presets).map(function(k){return btn(S.presets[k].title,function(){fromPreset(k)})})),
  h('p',{},btn('Criar todos os modelos iniciais',seedAll,'pri')),h('label',{class:'file'},'Importar pacote (.json) ',h('input',{type:'file',accept:'application/json',onchange:impo})))}
function createTemplate(){var name=h('input',{required:true,maxlength:200,'aria-label':'Nome do modelo'}),kind=h('select',{'aria-label':'Tipo de modelo'},['page','header','footer','section','template'].map(function(k){return h('option',{value:k},kindLabel(k))}));var d=h('dialog',{class:'dlg'},h('h3',{},'Novo modelo'),h('form',{onsubmit:function(e){e.preventDefault();api('/layouts','POST',{title:name.value,kind:kind.value}).then(function(r){d.close();return loadList().then(function(){return open(r.id)})}).catch(function(e){toast(e.message,1)})}},h('label',{class:'fld'},'Nome do modelo',name),h('label',{class:'fld'},'Tipo',kind),h('button',{type:'submit',class:'pri'},'Criar rascunho'),btn('Cancelar',function(){d.close()})));document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
function seedAll(){if(!confirm('Criar um rascunho para cada modelo inicial que ainda não existe? Nada é publicado.'))return;var have=S.layouts.map(function(l){return l.title}),ks=Object.keys(S.presets).filter(function(k){return have.indexOf(S.presets[k].title)<0});
 ks.reduce(function(p,k){return p.then(function(){return api('/presets','POST',{key:k})})},Promise.resolve()).then(loadList).then(function(){toast(ks.length+' modelo(s) criado(s) como rascunho.');render(true)}).catch(function(e){toast(e.message,1)})}
function expo(){api('/layouts/'+S.cur.id+'/export').then(function(p){var a=h('a',{href:URL.createObjectURL(new Blob([JSON.stringify(p,null,1)],{type:'application/json'})),download:'archcore-'+S.cur.id+'.json'});document.body.append(a);a.click();a.remove()}).catch(function(e){toast(e.message,1)})}
function impo(e){var f=e.target.files[0];if(!f)return;f.text().then(function(t){return api('/import','POST',{pack:JSON.parse(t)})}).then(function(r){return loadList().then(function(){return open(r.id)})}).then(function(){toast('Importado como rascunho.')}).catch(function(x){toast('Importação recusada: '+x.message,1)})}
function pub(){var note=h('input',{maxlength:200,'aria-label':'Descrição da publicação',placeholder:'Descrição (opcional)'}),c=S.cur,go,d;
 var item=function(t,x){return h('li',{},h('strong',{},t),h('span',{class:'mut'},x))};
 go=btn('Confirmar publicação',function(){go.disabled=true;save().then(function(){return api('/layouts/'+c.id+'/publish','POST',{note:note.value})}).then(function(){c.live=true;S.status='Publicado';d.close();toast('Publicado. Para voltar atrás, use Histórico.');return api('/layouts/'+c.id).then(function(j){S.revs=j.revisions||[];render(true)})}).catch(function(e){go.disabled=false;toast(e.message,1)})},'pri');
 d=h('dialog',{class:'dlg','aria-label':'Publicar alterações'},h('h3',{},'Publicar alterações'),h('ul',{class:'checks'},
   item('Documento',c.title+' · '+kindLabel(c.kind)),item('Escopo',(c.kind==='header'||c.kind==='footer'?'Região global: aparece em todas as páginas que a usam. ':'')+'Muda só a apresentação; preços e estoque continuam os mesmos.'),
   item('Rascunho',S.dirty?'Será salvo antes de publicar.':'Salvo no servidor.'),item('Recuperação',S.revs.length?S.revs.length+' publicação(ões) anterior(es) no histórico.':'Primeira publicação deste documento.')),
  h('label',{class:'fld'},'O que mudou',note),h('div',{class:'acts'},btn('Voltar ao editor',function(){d.close()}),btn('Ver prévia',openPreview),btn('Salvar rascunho',function(){save().then(function(){toast('Rascunho salvo.')}).catch(function(){})}),go));
 document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
function revDialog(){var d=h('dialog',{class:'dlg'},h('h3',{},'Histórico de publicações'),S.revs.length?h('ul',{class:'ls'},S.revs.map(function(r,i){return h('li',{},h('span',{},new Date(r.t*1000).toLocaleString('pt-BR')+(r.note?' — '+r.note:'')),
  h('button',{type:'button',onclick:function(){api('/layouts/'+S.cur.id+'/revision/'+i).then(function(j){commit(function(){S.doc=j.document});d.close();toast('Revisão carregada no editor (rascunho).')})}},'Abrir como rascunho'),
  h('button',{type:'button',class:'pri',onclick:function(){if(confirm('Restaurar e publicar esta revisão agora?'))api('/layouts/'+S.cur.id+'/rollback','POST',{index:i}).then(function(){d.close();return open(S.cur.id)}).then(function(){toast('Rollback publicado.')}).catch(function(e){toast(e.message,1)})}},'Restaurar e publicar'))})):h('p',{},'Nenhuma publicação anterior.'),btn('Fechar',function(){d.close()}));
 document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal()}
/* ---------- Global: design + roteamento ---------- */
var DS=null,RT=null;
function glob(){var box=h('div',{});if(!DS){Promise.all([api('/design'),api('/routes')]).then(function(r){DS=r[0];RT=r[1];render(false)});box.append(h('p',{},'Carregando…'));return box}
 var d=DS.design;
 box.append(h('h4',{},'Cores'),h('div',{class:'g2'},Object.keys(d.colors).map(function(k){return h('label',{},({bg:'Fundo',surface:'Superfície',surface2:'Superfície secundária',text:'Texto',muted:'Texto secundário',accent:'Destaque',on_accent:'Texto sobre destaque',line:'Borda',sm:'Pequeno',md:'Médio',lg:'Grande',xl:'Muito grande'}[k]||k),h('input',{type:'color',value:d.colors[k],oninput:function(e){d.colors[k]=e.target.value}}))})),
  h('h4',{},'Tipografia (hospedada no site)'),['font_head','font_body'].map(function(k){return h('label',{},k==='font_head'?'Títulos':'Texto',h('select',{onchange:function(e){d[k]=e.target.value}},DS.fonts.map(function(f){return h('option',{value:f,selected:d[k]===f},f)})))}),
  h('h4',{},'Arredondamento (px)'),h('div',{class:'g2'},Object.keys(d.radii).map(function(k){return h('label',{},({bg:'Fundo',surface:'Superfície',surface2:'Superfície secundária',text:'Texto',muted:'Texto secundário',accent:'Destaque',on_accent:'Texto sobre destaque',line:'Borda',sm:'Pequeno',md:'Médio',lg:'Grande',xl:'Muito grande'}[k]||k),h('input',{type:'number',min:0,max:999,value:d.radii[k],onchange:function(e){d.radii[k]=+e.target.value}}))})),
  h('h4',{},'Texturas (arte de marca)'),h('div',{},['cem-l','cem-d'].map(function(k){return h('div',{class:'mrow'},h('span',{},k==='cem-l'?'Cimento claro':'Cimento escuro'),btn(d.textures[k]?'Trocar ('+d.textures[k]+')':'Escolher',function(){mediaPick(function(id){d.textures[k]=id;render(false)})}),d.textures[k]?btn('Remover',function(){d.textures[k]=0;render(false)}):null)})),
  h('p',{},btn('Salvar design',function(){api('/design','PUT',{design:d}).then(function(r){DS.design=r.design;toast('Design salvo.');preview()}).catch(function(e){toast(e.message,1)})},'pri')),
  h('h4',{},'Onde cada modelo vale'),h('p',{class:'mut'},'Desligado = continua o Elementor/tema atual. Ative por tela somente após aprovar.'));
 var opts=function(kind,val,set){return h('select',{onchange:function(e){set(+e.target.value)}},h('option',{value:0},'— nenhum —'),S.layouts.filter(function(l){return l.kind===kind||(kind==='body'&&(l.kind==='page'||l.kind==='template'))}).map(function(l){return h('option',{value:l.id,selected:val===l.id},l.title+(l.live?'':' (rascunho)'))}))};
 var rows=Object.assign({'*':'Global (cabeçalho e rodapé padrão)'},RT.contexts);
 Object.keys(rows).forEach(function(k){var r=RT.routes[k]=RT.routes[k]||{on:false,header:0,body:0,footer:0};
  box.append(h('fieldset',{},h('legend',{},rows[k]),k!=='*'?h('label',{class:'chk'},h('input',{type:'checkbox',checked:!!r.on,onchange:function(e){r.on=e.target.checked}}),'Usar ArchCore nesta tela'):null,
   h('label',{},'Cabeçalho',opts('header',r.header,function(v){r.header=v})),k!=='*'?h('label',{},'Corpo',opts('body',r.body,function(v){r.body=v})):null,h('label',{},'Rodapé',opts('footer',r.footer,function(v){r.footer=v})),
   B.samples[k]?h('a',{href:B.samples[k]+(B.samples[k].indexOf('?')>-1?'&':'?')+'archcore_preview=1',target:'_blank',rel:'noopener'},'Abrir prévia (rascunho)'):null))});
 box.append(h('p',{},btn('Salvar atribuições',function(){api('/routes','PUT',{routes:RT.routes}).then(function(r){RT.routes=r.routes;toast('Atribuições salvas.')}).catch(function(e){toast(e.message,1)})},'pri')));return box}
/* ---------- seletor de mídia ---------- */
function mediaPick(cb){var d=h('dialog',{class:'dlg wide'}),grid=h('div',{class:'mg'}),q=h('input',{type:'search',placeholder:'Buscar imagem…','aria-label':'Buscar imagem'});
 function load(){wp('/media?media_type=image&per_page=40&_fields=id,alt_text,media_details,source_url&search='+encodeURIComponent(q.value)).then(function(l){grid.replaceChildren.apply(grid,l.map(function(m){var u=(m.media_details&&m.media_details.sizes&&m.media_details.sizes.thumbnail&&m.media_details.sizes.thumbnail.source_url)||m.source_url;
  return h('button',{type:'button',onclick:function(){cb(m.id);d.close()}},h('img',{src:u,alt:m.alt_text||'Imagem '+m.id,loading:'lazy'}))}));if(!l.length)grid.textContent='Nenhuma imagem.'}).catch(function(e){grid.textContent=e.message})}
 var t;q.addEventListener('input',function(){clearTimeout(t);t=setTimeout(load,250)});d.append(h('h3',{},'Biblioteca de mídia'),q,grid,btn('Fechar',function(){d.close()}));document.body.append(d);d.addEventListener('close',function(){d.remove()});d.showModal();load()}
/* ---------- inspetor ---------- */
function skel(n,l){var d=h('div',{class:'sk',role:'status','aria-label':l});for(var i=0;i<n;i++)d.append(h('i',{class:i%4===0?'b':''}));return d}
function inspector(){var f=S.sel&&find(S.sel);if(!f)return S.cur&&S.html==null&&!S.prevErr?[h('h3',{},'Propriedades'),skel(5,'Carregando propriedades')]:[h('h3',{},'Propriedades'),h('p',{class:'mut'},S.cur?'Clique em um elemento no canvas ou na árvore.':'')];
 var n=f.n,c=S.comps[n.type]||{props:{},label:n.type},out=[h('h3',{},nodeName(n)),h('p',{class:'mut crumb'},c.label+' · '+DEVN[S.dev]+(locked(n.id)?' · bloqueado':'')),h('div',{class:'acts'},btn('Duplicar',function(){dup(n.id)}),btn('↑',function(){mv(n.id,-1)}),btn('↓',function(){mv(n.id,1)}),f.p?btn('Excluir',function(){del(n.id)},'dng'):null)];
 if(S.dev!=='desktop')out.push(h('p',{class:'dev'},'Editando para '+(S.dev==='tablet'?'tablet':'celular')+' — layout e estilo valem só aqui; textos, imagens e links valem para todos.'));
 var tab=S.itab||'content';
 out.push(h('div',{class:'itabs',role:'tablist'},[['content','Conteúdo'],['layout','Layout'],['style','Estilo'],['advanced','Avançado']].map(function(t){return h('button',{type:'button',role:'tab','aria-selected':String(tab===t[0]),class:tab===t[0]?'on':'',onclick:function(){S.itab=t[0];render(false)}},t[1])})));
 if(f.p){var homes=[];walk(S.doc.root,function(x){if(S.comps[x.type].container&&x!==f.p&&!isDesc(n,x.id)&&destination(n,x.id,'inside'))homes.push(x)});
  if(tab==='layout'&&homes.length)out.push(h('label',{class:'fld'},'Mover para dentro de',h('select',{'aria-label':'Mover para dentro de',onchange:function(e){if(e.target.value)moveInto(n.id,e.target.value)}},h('option',{value:''},'— escolher bloco —'),homes.map(function(x){return h('option',{value:x.id},(x===S.doc.root?'Página (raiz)':S.comps[x.type].label+' · '+x.id.slice(-4)))}))))}
 if(tab==='layout')out.push(h('label',{class:'chk'},h('input',{type:'checkbox',checked:!!S.link,onchange:function(e){S.link=e.target.checked}}),'Mesmo valor nos 4 lados'));
 var boxes={},main=out;
 Object.keys(c.props).forEach(function(k){var p=c.props[k],all=!p.responsive;if((p.group||'content')!==tab)return;
  /* Blueprint p.14–15: os quatro lados juntos, em duas colunas. */
  var side4=k.match(/^st_([pm])[trbl]$/),out=main;if(side4){if(!boxes[side4[1]]){boxes[side4[1]]=h('fieldset',{class:'sides'},h('legend',{},side4[1]==='p'?'Espaço interno (padding)':'Espaço externo (margem)'));main.push(boxes[side4[1]])}var cell=h('div',{});boxes[side4[1]].appendChild(cell);out={push:function(){[].forEach.call(arguments,function(x){cell.appendChild(x)})}}}
  if(k==='term'&&c.props.source){var src=(n.props&&n.props.source)||c.props.source.default;if(src!=='category'&&src!=='curated')return}
  /* Mesma cascata do CSS publicado: celular herda do tablet, que herda do computador. */
  var R=n.responsive||{},own=S.dev==='desktop'||all?n.props:(R[S.dev]||{}),from=S.dev==='mobile'&&(R.tablet||{})[k]!==undefined?'tablet':'computador';
  var base=from==='tablet'&&!all?R.tablet[k]:n.props[k],val=own[k]!==undefined?own[k]:S.dev!=='desktop'&&base!==undefined?base:(p.default!==undefined?p.default:''),bound=n.bind&&n.bind[k];
  var revert=function(){commit(function(){delete n.responsive[S.dev][k];if(!Object.keys(n.responsive[S.dev]).length)delete n.responsive[S.dev];if(!Object.keys(n.responsive).length)delete n.responsive})};
  var set=function(v){if(blocked(n.id))return;commit(function(){var side=S.link&&k.match(/^st_([pm])[trbl]$/);(side?['t','r','b','l'].map(function(x){return 'st_'+side[1]+x}):[k]).forEach(function(key){if(all){if(p.css&&v==='')delete n.props[key];else n.props[key]=v}else if(S.dev==='desktop'&&!p.css)n.props[key]=v;else setProp(n,key,v)})})};
  if(p.css){out.push(h('label',{class:'fld'},p.label,cssField(p,val,set)));
   if(own[k]!==undefined&&own[k]!=='')out.push(h('div',{class:'inh'},h('span',{class:'chip'},S.dev==='desktop'?'Definido':'Sobrescrita ativa'),btn(S.dev==='desktop'?'Limpar':'Voltar ao do '+from,function(){commit(function(){setProp(n,k,'')})})));
   else if(S.dev!=='desktop'&&!all&&val!=='')out.push(h('div',{class:'inh'},h('span',{class:'chip'},'Herdado do '+from)));
   return}
  out.push(h('label',{class:'fld'},(c.props.term&&k==='source'?'Quais produtos mostrar?':c.props.term&&k==='term'?(nodeSource()==='curated'?'Qual lista de produtos?':'Qual categoria?'):p.label||lbl(k)),h('small',{class:'mut'},c.props.term&&k==='source'?SRCHELP[nodeSource()]:c.props.term&&k==='term'?(nodeSource()==='curated'?'“Seleção atual” é a lista de Marketing › Vitrine.':'Só aparecem produtos desta categoria.'):p.description||description(p)),bound?h('em',{},'Vinculado: '+sourceLabel(bound)):field(k,k==='source'&&c.props.term?Object.assign({},p,{option_labels:SRCNAME}):p,val,set)));
  if(S.dev!=='desktop'&&!all)out.push(own[k]!==undefined?h('div',{class:'inh'},h('span',{class:'chip'},'Sobrescrita ativa'),btn('Voltar ao do '+from,revert)):h('div',{class:'inh'},h('span',{class:'chip'},'Herdado do '+from)))});
 if(tab==='content'){
  if(c.props.term&&c.props.source)out.push(btn('Pré-visualizar produtos',openPreview));
  if(f.p)out.push(btn('Salvar como seção',function(){saveSection(n.id)}));
  var bk=Object.keys(c.props).filter(function(k){return !c.props[k].css&&['string','text','int','url'].indexOf(c.props[k].type)>-1});
  if(bk.length&&S.sources.length)out.push(h('details',{},h('summary',{},'Dados dinâmicos'),bk.map(function(k){return h('label',{class:'fld'},(c.props[k].label||lbl(k)),h('select',{onchange:function(e){commit(function(){n.bind=n.bind||{};if(e.target.value)n.bind[k]=e.target.value;else delete n.bind[k];if(!Object.keys(n.bind).length)delete n.bind})}},h('option',{value:''},'— valor fixo —'),S.sources.map(function(s){return h('option',{value:s,selected:n.bind&&n.bind[k]===s},sourceLabel(s))})))})));
  var w=n.when||{op:''};out.push(h('details',{open:!!n.when},h('summary',{},'Visibilidade condicional'),h('label',{class:'fld'},'Mostrar quando',h('select',{onchange:function(e){commit(function(){if(!e.target.value)delete n.when;else n.when=(e.target.value==='eq'||e.target.value==='ne')?{op:e.target.value,source:S.sources[0],value:''}:{op:e.target.value}})}},h('option',{value:''},'Sempre'),B.conds.map(function(o){return h('option',{value:o[0],selected:w.op===o[0]},o[1])}))),
   (w.op==='eq'||w.op==='ne')?[h('label',{class:'fld'},'Fonte',h('select',{onchange:function(e){commit(function(){n.when.source=e.target.value})}},S.sources.map(function(s){return h('option',{value:s,selected:w.source===s},sourceLabel(s))}))),h('label',{class:'fld'},'Valor',h('input',{value:w.value||'',onchange:function(e){commit(function(){n.when.value=e.target.value})}}))]:null));}
 return out}
function kindLabel(k){return {page:'Página',template:'Modelo',header:'Cabeçalho',footer:'Rodapé',section:'Seção'}[k]||k}
function lbl(k){var L={text:'Texto',title:'Título',href:'Link',cta:'Texto do botão',media:'Imagem',alt:'Texto alternativo',level:'Nível',align:'Alinhamento',gap:'Espaço entre itens',pad:'Espaço interno',surface:'Fundo',radius:'Arredondamento',cols:'Colunas',size:'Tamanho',source:'Origem',term:'Categoria',limit:'Quantidade',productId:'Produto',ids:'Produtos do look',quick:'Visualização rápida',tag:'Tag HTML',variant:'Estilo',layout:'Seção',code:'Código do cupom',note:'Observação',location:'Unidade/menu',html:'Conteúdo',label:'Rótulo (acessibilidade)',part:'Parte',mode:'Modo',eager:'Carregar já',placeholder:'Texto de apoio',images:'Mostrar imagens',price:'Preço',categories:'Categorias',sort:'Ordenação'};return L[k]||EXTRA[k]||k.replace(/([a-z])([A-Z])/g,'$1 $2').replace(/_/g,' ')}
var EXTRA={"marker": "Marcador", "weight": "Espessura", "line": "Traço", "length": "Comprimento", "poster": "Capa do vídeo", "crop": "Recorte", "icon": "Ícone", "eyebrow": "Texto acima do título", "highlight": "Trecho destacado", "cta2": "Texto do botão secundário", "href2": "Link secundário", "art": "Arte de destaque", "art_alt": "Texto alternativo da arte", "bg": "Fundo", "coupon_note": "Observação do cupom", "trust": "Mensagem de confiança", "chip_cats": "Mostrar categorias em botões", "max_price": "Preço máximo", "new_chip": "Rótulo de novidades", "kicker": "Texto de abertura", "dark": "Tema escuro", "pay": "Formas de pagamento", "pay_note": "Observação do pagamento", "places": "Lojas e endereços", "brand": "Nome da marca", "logo": "Logotipo", "authTitle": "Título de acesso à conta", "authText": "Texto de acesso à conta", "google": "Acesso com Google", "orient": "Direção", "items": "Itens (um por linha)", "menu": "Menu", "menu1": "Menu do rodapé", "slugs": "Identificadores de categorias", "hot": "Categoria em destaque", "placement": "Local de exibição", "interval": "Intervalo de rotação (s)", "maps": "Link do mapa", "route": "Texto de como chegar", "handle": "Nome de usuário", "tiktok": "TikTok", "facebook": "Facebook", "instagram": "Instagram", "about": "Sobre a loja", "sticky": "Manter visível ao rolar", "wishlist": "Link dos favoritos", "account": "Mostrar conta", "width": "Largura", "m1": "Mensagem 1", "m2": "Mensagem 2", "m3": "Mensagem 3", "m4": "Mensagem 4", "m5": "Mensagem 5", "m6": "Mensagem 6", "t1": "Título 1", "t2": "Título 2", "t3": "Título 3", "chips": "Atalhos", "crumbs": "Navegação estrutural", "sizes": "Tamanhos"};
function description(p){return {string:'Texto curto',text:'Texto em várias linhas',rich:'Texto com formatação permitida',int:'Número inteiro',bool:'Ative ou desative',url:'Endereço de destino',media:'Imagem da biblioteca de mídia',color:'Cor em hexadecimal',enum:'Selecione uma opção'}[p.type]+(p.responsive?' · ajuste por dispositivo':'')+(p.max?' · até '+p.max+' caracteres':'')}
function sourceLabel(s){return {'wc.in_stock':'Produto em estoque','wc.on_sale':'Produto em oferta','wc.has_items':'Carrinho com itens','wc.product.title':'Título do produto','site.name':'Nome do site'}[s]||s}
function field(k,p,v,set){var t=p.type,ch=function(e){set(e.target.value)};
 if(p.control==='gallery')return galleryField(v,set);
 if(k==='term'&&nodeSource()==='curated')return collectionPick(v,set);
 if(p.control==='product'||k==='productId')return pick('/products?q=',v,set,'Buscar produto…');
 if(p.control==='term'||k==='term')return h('select',{onchange:ch},h('option',{value:''},'— escolha —'),S.terms.map(function(x){return h('option',{value:x.slug,selected:v===x.slug},x.name)}));
 if(p.control==='layout'||k==='layout')return h('select',{onchange:function(e){set(+e.target.value)}},h('option',{value:0},'— escolha —'),S.layouts.filter(function(l){return l.kind==='section'}).map(function(l){return h('option',{value:l.id,selected:v===l.id},l.title)}));
 if(p.control==='products'||k==='ids')return multiProducts(v,set);
 if(t==='enum')return h('select',{onchange:ch},p.options.map(function(o){return h('option',{value:o,selected:String(v)===String(o)},(p.option_labels||{})[o]||choice(o))}));
 if(t==='bool')return h('input',{type:'checkbox',checked:!!v,onchange:function(e){set(e.target.checked)}});
 if(t==='int')return h('input',{type:'number',min:p.min,max:p.max_v,value:v,onchange:function(e){set(+e.target.value)}});
 if(t==='color')return h('input',{type:'color',value:v||'#111111',oninput:ch});
 if(t==='media')return h('span',{class:'mrow'},btn(v?'Imagem '+v:'Escolher',function(){mediaPick(set)}),v?btn('Remover',function(){set(0)}):null);
 if(t==='text'||t==='rich')return h('textarea',{rows:4,maxlength:p.max,onchange:ch},v);
 return h('input',{type:t==='url'?'url':'text',maxlength:p.max,value:v,onchange:ch})}
function choice(k){return {"solid": "Contínua", "dashed": "Tracejada", "short": "Curta", "bullet": "Marcador", "number": "Número", "check": "Visto", "1": "Fina", "2": "Média", "4": "Grossa", "square": "Quadrada", "natural": "Original", "curated": "Escolhidos pela loja", "none": "Nenhum", "white": "Branco", "gray": "Cinza", "cement-l": "Cimento claro", "cement-d": "Cimento escuro", "ink": "Escuro", "surface": "Superfície", "surface2": "Superfície secundária", "full": "Completo", "wrap": "Largura do conteúdo", "narrow": "Estreito", "md": "Médio", "lg": "Grande", "xl": "Muito grande", "start": "Início", "center": "Centro", "end": "Fim", "medium": "Médio", "large": "Grande", "primary": "Principal", "secondary": "Secundário", "ghost": "Discreto", "accent": "Destaque", "recent": "Recentes", "featured": "Em destaque", "sale": "Em oferta", "popular": "Mais vendidos", "category": "Categoria", "row": "Linha", "column": "Coluna", "link": "Link", "soon": "Em breve", "hidden": "Oculto", "cart": "Carrinho", "checkout": "Finalização da compra", "tracking": "Rastreamento", "truck": "Caminhão", "pix": "Pix", "swap": "Troca", "chat": "Conversa", "shield": "Proteção", "store": "Loja", "home": "Página inicial", "product": "Produto", "shortcode": "Área incorporada", "never": "Nunca", "guest": "Visitante", "always": "Sempre", "div": "Bloco", "section": "Seção", "main": "Conteúdo principal", "aside": "Conteúdo complementar", "nav": "Navegação"}[k]||k}
function nodeSource(){var s=S.sel&&find(S.sel);return s&&s.n.props&&s.n.props.source}
var COLS=null;
function collectionPick(v,set){var sel=h('select',{'aria-label':'Coleção',onchange:function(e){set(e.target.value)}});
 function fill(){sel.replaceChildren.apply(sel,[{slug:'',title:'Seleção atual'}].concat(COLS||[],v&&!(COLS||[]).some(function(c){return c.slug===v})?[{slug:v,title:v+' (não encontrada)'}]:[]).map(function(c){return h('option',{value:c.slug},c.title)}));sel.value=v||''}
 fill();api('/collections').then(function(r){COLS=r.collections;fill()}).catch(function(){});return sel}
var UNIT=/^(auto|0|-?\d{1,4}(\.\d{1,2})?(px|%|rem|em|vw|vh))$/;
var CH={block:'Bloco',flex:'Flexível',grid:'Grade',none:'Oculto',row:'Lado a lado',column:'Em coluna','row-reverse':'Lado a lado (invertido)','column-reverse':'Coluna (invertida)',nowrap:'Não quebrar',wrap:'Quebrar','wrap-reverse':'Quebrar (invertido)','flex-start':'Início',center:'Centro','flex-end':'Fim',stretch:'Esticar',baseline:'Linha de base','space-between':'Espaço entre','space-around':'Espaço ao redor','space-evenly':'Espaço igual',start:'Início',end:'Fim',left:'Esquerda',right:'Direita',static:'Normal',relative:'Relativa',absolute:'Sobreposta (absoluta)',fixed:'Fixa na tela',sticky:'Gruda ao rolar',visible:'Mostrar',hidden:'Cortar',auto:'Rolagem automática',scroll:'Sempre rolar'};
/* Valida no navegador com a mesma forma aceita na renderização; o servidor ignora o que não passar. */
function cssField(p,v,set){
 if(p.choices)return h('select',{'aria-label':p.label,onchange:function(e){set(e.target.value)}},h('option',{value:''},'— padrão —'),p.choices.map(function(o){return h('option',{value:o,selected:v===o},CH[o]||o)}));
 var kind=p.css,num=kind==='tracks'||kind==='small'||kind==='z'||kind==='percent';
 if(kind==='color')return h('span',{class:'mrow'},h('input',{type:'color','aria-label':p.label,value:v||'#000000',onchange:function(e){set(e.target.value)}}),v?v:'padrão');
 return h('input',{'aria-label':p.label,value:v,inputmode:num?'numeric':'text',placeholder:num?'padrão':'ex.: 24px, 50%',onchange:function(e){var x=e.target.value.trim();if(/^-?\d+(\.\d+)?$/.test(x)&&!num&&x!=='0')x+='px';
  if(x!==''&&!(num?/^-?\d{1,4}$/.test(x):UNIT.test(x))){toast('Valor não aceito. Use px, %, rem, em, vw, vh ou auto.',1);e.target.value=v;return}set(x)}})}
function galleryField(v,set){var ids=String(v||'').split(',').filter(Boolean);return h('span',{},h('span',{class:'mrow'},ids.map(function(id,i){return btn('Imagem '+id+' ×',function(){set(ids.filter(function(_,j){return j!==i}).join(','))},'','Remover')})),btn('Adicionar imagem',function(){mediaPick(function(id){set(ids.concat(String(id)).slice(0,24).join(','))})}))}
function multiProducts(v,set){var ids=String(v||'').split(/[,\s]+/).filter(Boolean);return h('span',{},h('span',{class:'mrow'},ids.map(function(id){return btn('Produto '+id+' ×',function(){set(ids.filter(function(x){return x!==id}).join(','))})})),pick('/products?q=','',function(id){if(!ids.includes(String(id)))set(ids.concat(String(id)).join(','))},'Adicionar produto…'))}
function pick(url,v,set,ph){var o=h('ul',{class:'ls'}),i=h('input',{type:'search',placeholder:ph,'aria-label':ph});var t;i.addEventListener('input',function(){clearTimeout(t);t=setTimeout(function(){api(url.replace('?q=','?q=')+encodeURIComponent(i.value)).then(function(l){o.replaceChildren.apply(o,l.map(function(p){return h('li',{},h('button',{type:'button',onclick:function(){set(p.id)}},p.name+(p.stock?'':' (sem estoque)')))}))})},250)});return h('span',{},h('small',{},'Atual: '+(v||'—')),i,o)}
document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&!/INPUT|TEXTAREA|SELECT/.test((document.activeElement||{}).tagName||'')){if(e.key==='z'){e.preventDefault();e.shiftKey?redo():undo()}else if(e.key==='y'){e.preventDefault();redo()}}
 if(e.key==='Delete'&&S.sel&&!/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName))del(S.sel)});
window.addEventListener('beforeunload',function(e){if(S.dirty){e.preventDefault();e.returnValue=''}});
try{var th=localStorage.getItem('archpanel-theme');document.documentElement.dataset.theme=th==='dark'||th==='light'?th:matchMedia('(prefers-color-scheme:dark)').matches?'dark':'light'}catch(e){}
addEventListener('orientationchange',function(){setTimeout(fitIfNeeded,300)});
/* Pan: arrastar a área vazia do canvas (ou botão do meio) rola o palco; Esc/soltar encerra. */
document.addEventListener('pointerdown',function(e){var c=e.target.closest&&e.target.closest('.center');if(!c||!(e.target===c||e.target.classList.contains('stage')||e.button===1)||(e.button&&e.button!==1))return;e.preventDefault();var x=e.clientX,y=e.clientY,l=c.scrollLeft,t=c.scrollTop;c.classList.add('panning');try{c.setPointerCapture(e.pointerId)}catch(_){}
 function mv(m){c.scrollLeft=l-(m.clientX-x);c.scrollTop=t-(m.clientY-y)}function up(){c.classList.remove('panning');c.removeEventListener('pointermove',mv);c.removeEventListener('pointerup',up);c.removeEventListener('pointercancel',up)}
 c.addEventListener('pointermove',mv);c.addEventListener('pointerup',up);c.addEventListener('pointercancel',up)});
var BOOT=window.__acBoot||{stage:function(){},done:function(){},fail:function(){}};BOOT.stage('Carregando componentes e modelos…');
Promise.all([api('/components'),api('/layouts'),api('/presets'),api('/terms')]).then(function(r){BOOT.stage('Montando o editor…');S.comps=r[0].components;Object.keys(S.comps).forEach(function(k){var c=S.comps[k];c.label={'Container':'Contêiner','Newsletter':'Inscrição em novidades'}[c.label]||c.label});S.sources=r[0].sources;S.layouts=r[1];S.presets=r[2];S.terms=r[3];render(true);var id=+new URLSearchParams(location.search).get('id');return id?open(id).then(function(){S.booted=true;return S.whenReady()}):0}).then(function(){S.booted=true;ready_();BOOT.done()}).catch(function(e){BOOT.fail(/nonce|permiss|401|403/i.test(e.message+(e.code||''))?'Sua sessão expirou ou não tem permissão. Entre novamente.':'Não foi possível abrir o Studio: '+e.message)});
window.__archcore=S;
window.__acTab=function(t){S.tab=t;render(true)};
})();

/* Celular: um painel por vez, em tela cheia; nenhuma função é retirada. */
(function(){var views=[['insert','left','Inserir','M12 5v14M5 12h14'],['layers','left','Camadas','M4 8l8-4 8 4-8 4zM4 13l8 4 8-4'],['edit','right','Editar','M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4'],['preview','center','Prévia','M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z']],nav=document.createElement('nav'),on='preview';nav.className='mviews';nav.setAttribute('aria-label','Áreas do editor');
function show(v){var key=v==='center'?'preview':v==='right'?'edit':v==='left'?(on==='layers'?'layers':'insert'):v,view=views.filter(function(x){return x[0]===key})[0][1];on=key;document.body.dataset.view=view;[].forEach.call(nav.children,function(b){b.setAttribute('aria-pressed',String(b.dataset.v===key))})}
views.forEach(function(v){var b=document.createElement('button');b.type='button';b.dataset.v=v[0];var s=document.createElementNS('http://www.w3.org/2000/svg','svg'),p=document.createElementNS('http://www.w3.org/2000/svg','path');s.setAttribute('viewBox','0 0 24 24');s.setAttribute('aria-hidden','true');p.setAttribute('d',v[3]);s.appendChild(p);b.appendChild(s);b.appendChild(document.createTextNode(v[2]));
 b.onclick=function(){if(v[0]==='insert'&&window.__acTab)window.__acTab('comp');if(v[0]==='layers'&&window.__acTab)window.__acTab('tree');show(v[0])};nav.appendChild(b)});
document.body.appendChild(nav);window.__acView=show;show('preview');})();

/* Teclado virtual: as gavetas sobem junto. */
(function(){var v=window.visualViewport;if(!v)return;function f(){document.documentElement.style.setProperty('--kb',Math.max(0,innerHeight-v.height-v.offsetTop)+'px')}v.addEventListener('resize',f);v.addEventListener('scroll',f)})();
/* A barra inferior muda de altura (ícones, área segura): quem fica acima dela usa a medida real. */
(function(){var n=document.querySelector('.mviews');if(!n||!window.ResizeObserver)return;new ResizeObserver(function(){document.documentElement.style.setProperty('--nav',n.offsetHeight+'px')}).observe(n)})();
/* A escolha dos produtos em linguagem de loja: o nome diz o que aparece. */
var SRCNAME={recent:'Os mais novos (todas as categorias)',featured:'Os marcados como destaque',sale:'Os que estão em promoção',popular:'Os mais vendidos (todas as categorias)',category:'Só uma categoria (ex.: Tênis)',curated:'Os que eu escolhi em Marketing › Vitrine'};
var SRCHELP={recent:'A vitrine mostra os últimos produtos cadastrados, de qualquer categoria.',featured:'Mostra os produtos que você marcou como destaque no catálogo.',sale:'Mostra produtos com preço promocional, de qualquer categoria.',popular:'Mostra o que mais vende, de qualquer categoria.',category:'Escolha a categoria logo abaixo.',curated:'Mostra exatamente os produtos escolhidos, na sua ordem.'};
