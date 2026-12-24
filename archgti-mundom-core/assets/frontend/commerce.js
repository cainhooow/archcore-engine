window.agmRelease="1.2.0-alpha.46";/* release marker (MUNDO-234), see commerce.css */
/* ArchCore — interações da vitrine. Carrinho somente pela Store API do WooCommerce (preços, totais e estoque
   vêm do servidor; aqui só se exibe). Sem dependências; jQuery é usado apenas se existir, para avisar o WooCommerce. */
(function(){
  'use strict';
  var d=document,bag=d.getElementById('ac-bag'),api=bag&&bag.getAttribute('data-api'),nonce=bag&&bag.getAttribute('data-nonce'),lastFocus=null,cartCache=null;
  var $=function(s,c){return (c||d).querySelector(s);},$$=function(s,c){return Array.prototype.slice.call((c||d).querySelectorAll(s));};
  function esc(s){var e=d.createElement('div');e.textContent=s==null?'':String(s);return e.innerHTML;}
  function fmt(p,key){if(!p)return '';var n=parseInt(p[key||'price'],10)/Math.pow(10,p.currency_minor_unit||0),parts=n.toFixed(p.currency_minor_unit||0).split('.');
    parts[0]=parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,p.currency_thousand_separator||'.');return (p.currency_prefix||'')+parts.join(p.currency_decimal_separator||',')+(p.currency_suffix||'');}
  var brl=window.Intl?new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}):{format:function(n){return 'R$ '+n.toFixed(2).replace('.',',');}};
  var ICON={bag:'<svg class="ac-i" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>',
    minus:'<svg class="ac-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 12h12"/></svg>',
    plus:'<svg class="ac-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg>',
    trash:'<svg class="ac-i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 7h14M10 7V5h4v2M7 7l1 13h8l1-13"/></svg>',
    check:'<svg class="ac-i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>'};

  /* ---------- gavetas ---------- */
  var scrim=$('.ac-scrim');
  function openSheet(id,from){var s=d.getElementById(id);if(!s)return;$$('.ac-sheet:not([hidden])').forEach(function(o){if(o!==s)o.hidden=true;});
    lastFocus=from||d.activeElement;s.hidden=false;if(scrim)scrim.hidden=false;d.body.classList.add('ac-lock');
    $$('[aria-controls="'+id+'"]').forEach(function(b){b.setAttribute('aria-expanded','true');});
    setTimeout(function(){var f=s.querySelector('button,a,input,select');if(f)f.focus();},40);if(id==='ac-bag')loadCart();}
  function closeSheets(){var any=false;$$('.ac-sheet').forEach(function(s){if(!s.hidden){any=true;s.hidden=true;}});if(scrim)scrim.hidden=true;d.body.classList.remove('ac-lock');
    $$('[aria-expanded=true][aria-controls]').forEach(function(b){b.setAttribute('aria-expanded','false');});if(any&&lastFocus&&lastFocus.focus)lastFocus.focus();}
  d.addEventListener('keydown',function(e){
    if(e.key==='Escape'){closeSheets();$$('.ac-search__out').forEach(function(o){o.hidden=true;});return;}
    if(e.key==='Tab'){var s=$('.ac-sheet:not([hidden])');if(!s)return;var f=$$('a[href],button:not([disabled]),input:not([type=hidden]),select',s).filter(function(x){return x.offsetParent!==null;});if(!f.length)return;
      if(e.shiftKey&&d.activeElement===f[0]){e.preventDefault();f[f.length-1].focus();}else if(!e.shiftKey&&d.activeElement===f[f.length-1]){e.preventDefault();f[0].focus();}}
  });

  /* ---------- toast e contadores ---------- */
  var toastT;function toast(msg){var t=$('.ac-toast');if(!t)return;t.innerHTML=ICON.check+'<span>'+esc(msg)+'</span>';t.hidden=false;clearTimeout(toastT);toastT=setTimeout(function(){t.hidden=true;},2600);}
  function setCount(n){$$('[data-ac-count]').forEach(function(c){c.textContent=n;c.hidden=!n;});var t=$('[data-ac-count-text]');if(t)t.textContent=n?'('+n+')':'';}

  /* ---------- Store API ---------- */
  function store(path,body){
    var o={method:body?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json'}};
    if(body){o.body=JSON.stringify(body);o.headers.Nonce=nonce;}
    return fetch(api+path,o).then(function(r){var n=r.headers.get('Nonce');if(n)nonce=n;return r.json().then(function(j){if(!r.ok)throw j;return j;});});
  }
  function renderCart(c){cartCache=c;setCount(c.items_count||0);if(!bag)return;var list=$('[data-ac-bag-list]',bag),foot=$('[data-ac-bag-foot]',bag);
    if(!c.items||!c.items.length){list.innerHTML='<div class="ac-bag__empty">'+ICON.bag+'<p>Sua sacola está vazia.</p><a class="ac-btn ac-btn--ghost" href="'+esc(bag.getAttribute('data-shop')||'/')+'" data-ac-sheet-close>Continuar comprando</a></div>';foot.hidden=true;return;}
    list.innerHTML=c.items.map(function(i){var img=i.images&&i.images[0]?'<img src="'+esc(i.images[0].thumbnail)+'" alt="" loading="lazy">':'<span></span>';
      var meta=(i.variation||[]).map(function(v){return esc(v.attribute)+': '+esc(v.value);}).join(' · ');
      return '<div class="ac-bag__item" data-key="'+esc(i.key)+'">'+img+'<div><h3><a href="'+esc(i.permalink)+'">'+esc(i.name)+'</a></h3><p class="ac-bag__meta">'+meta+'</p>'
        +'<div class="ac-qty"><button type="button" data-ac-q="-1" aria-label="Diminuir quantidade">'+ICON.minus+'</button><span aria-live="polite">'+i.quantity+'</span><button type="button" data-ac-q="1" aria-label="Aumentar quantidade"'+(i.quantity_limits&&i.quantity>=i.quantity_limits.maximum?' disabled':'')+'>'+ICON.plus+'</button></div></div>'
        +'<div class="ac-bag__right"><button type="button" class="ac-bag__rm" data-ac-rm aria-label="Remover '+esc(i.name)+'">'+ICON.trash+'</button><strong>'+fmt(i.totals?Object.assign({},c.totals,{price:i.totals.line_subtotal}):i.prices)+'</strong></div></div>';}).join('');
    $('[data-ac-bag-sub]',bag).textContent=fmt(Object.assign({},c.totals,{price:c.totals.total_items}));foot.hidden=false;}
  function loadCart(){if(!api)return;store('cart').then(renderCart).catch(function(){$('[data-ac-bag-list]',bag).innerHTML='<p class="ac-empty">Não foi possível carregar a sacola agora.</p>';});}
  function addItem(id,qty){return store('cart/add-item',{id:parseInt(id,10),quantity:qty||1}).then(function(c){renderCart(c);if(window.jQuery)jQuery(d.body).trigger('wc_fragment_refresh');return c;});}
  function errMsg(e){if(!e||!e.message)return 'Não foi possível adicionar. Tente novamente.';var t=d.createElement('textarea');t.innerHTML=String(e.message).replace(/<[^>]+>/g,'');return t.value;}   // textarea decodifica &quot; sem executar marcação

  /* ---------- cliques ---------- */
  d.addEventListener('click',function(e){
    var t=e.target.closest('[data-ac-sheet],[data-ac-sheet-close],[data-ac-qv],.ac-sizes button,[data-ac-add],[data-ac-q],[data-ac-rm],.ac-chips button,[data-ac-look-add],[data-ac-copy],[data-ac-search-focus],[data-ac-next],[data-ac-prev],.ac-vchips button');
    if(!t)return;
    if(t.hasAttribute('data-ac-sheet')){e.preventDefault();openSheet(t.getAttribute('data-ac-sheet'),t);return;}
    if(t.hasAttribute('data-ac-sheet-close')){if(t.tagName==='A')return closeSheets();e.preventDefault();closeSheets();return;}
    if(t.hasAttribute('data-ac-qv')){e.preventDefault();quick(t.getAttribute('data-ac-qv'),t);return;}
    if(t.matches('.ac-sizes button')){var g=t.parentNode;$$('button',g).forEach(function(b){b.setAttribute('aria-checked',b===t?'true':'false');});g.classList.remove('is-need');return;}
    if(t.hasAttribute('data-ac-add')){var card=t.closest('[data-ac-card]'),id=t.getAttribute('data-ac-add')||t.getAttribute('data-ac-add-default');
      if(!id){var sel=card&&$('.ac-sizes [aria-checked=true]',card);if(!sel){var sz=card&&$('.ac-sizes',card);if(sz){sz.classList.remove('is-need');void sz.offsetWidth;sz.classList.add('is-need');var f=$('button',sz);if(f)f.focus();}toast('Escolha o tamanho');return;}id=sel.getAttribute('data-v');}
      t.classList.add('is-busy');addItem(id,1).then(function(){t.classList.remove('is-busy');t.classList.add('is-done');setTimeout(function(){t.classList.remove('is-done');},1400);toast('Adicionado à sacola');openSheet('ac-bag',t);})
        .catch(function(err){t.classList.remove('is-busy');toast(errMsg(err));});return;}
    if(t.hasAttribute('data-ac-q')||t.hasAttribute('data-ac-rm')){var it=t.closest('[data-key]'),key=it.getAttribute('data-key'),cur=cartCache&&cartCache.items.filter(function(x){return x.key===key;})[0];if(!cur)return;
      it.style.opacity='.5';var q=t.hasAttribute('data-ac-rm')?0:cur.quantity+parseInt(t.getAttribute('data-ac-q'),10);
      (q<=0?store('cart/remove-item',{key:key}):store('cart/update-item',{key:key,quantity:q})).then(renderCart).catch(function(err){it.style.opacity='';toast(errMsg(err));});return;}
    if(t.matches('.ac-chips button')){filter(t);return;}
    if(t.hasAttribute('data-ac-look-add')){lookAdd(t);return;}
    if(t.hasAttribute('data-ac-copy')){var c=t.getAttribute('data-ac-copy');if(navigator.clipboard)navigator.clipboard.writeText(c).then(function(){toast('Cupom '+c.toUpperCase()+' copiado');});return;}
    if(t.hasAttribute('data-ac-search-focus')){var s=$('#ac-s');if(s){window.scrollTo({top:0,behavior:'smooth'});setTimeout(function(){s.focus();},250);}return;}
    if(t.hasAttribute('data-ac-next')||t.hasAttribute('data-ac-prev')){var tr=t.closest('.ac-carousel').querySelector('.ac-carousel__track');tr.scrollBy({left:(t.hasAttribute('data-ac-next')?1:-1)*tr.clientWidth*.8,behavior:'smooth'});return;}
    if(t.matches('.ac-vchips button')){var w=t.parentNode,se=w.nextElementSibling;$$('button',w).forEach(function(b){b.setAttribute('aria-pressed',b===t?'true':'false');});if(se){se.value=t.getAttribute('data-v');if(window.jQuery)jQuery(se).trigger('change');else se.dispatchEvent(new Event('change',{bubbles:true}));}}
  });

  /* ---------- visualização rápida ---------- */
  function quick(id,from){var s=d.getElementById('ac-qv');if(!s)return;var b=$('[data-ac-qv-body]',s);b.innerHTML='<p class="ac-empty">Carregando…</p>';openSheet('ac-qv',from);
    fetch(s.getAttribute('data-src')+id,{credentials:'omit'}).then(function(r){return r.ok?r.json():Promise.reject();}).then(function(j){b.innerHTML=j.html;var f=$('button,a',b);if(f)f.focus();})
      .catch(function(){b.innerHTML='<p class="ac-empty">Não foi possível abrir agora. Abra a página do produto.</p>';});}

  /* ---------- vitrine com filtros ---------- */
  function filter(btn){var sc=btn.closest('[data-ac-showcase]'),f=btn.getAttribute('data-f'),shown=0;
    $$('.ac-chips button',sc).forEach(function(b){var on=b===btn;b.classList.toggle('is-on',on);b.setAttribute('aria-pressed',on?'true':'false');});
    $$('[data-ac-card]',sc).forEach(function(c){var ok=f==='*'||(f.indexOf('cat:')===0&&(' '+c.getAttribute('data-cats')+' ').indexOf(' '+f.slice(4)+' ')>-1)||(f.indexOf('max:')===0&&parseFloat(c.getAttribute('data-price'))<=parseFloat(f.slice(4)))||(f==='new'&&c.getAttribute('data-new')==='1');
      c.hidden=!ok;if(ok)shown++;});var n=$('[data-ac-none]',sc);if(n)n.hidden=shown>0;}

  /* ---------- Compre o look ---------- */
  function lookSum(l){var t=0,n=0;$$('.ac-look__row',l).forEach(function(r){var on=$('[data-ac-look-item]',r).checked;r.classList.toggle('is-off',!on);if(on){t+=parseFloat(r.getAttribute('data-price'))||0;n++;}});
    $('[data-ac-look-total]',l).textContent=brl.format(t);var b=$('[data-ac-look-add] span',l);if(b)b.textContent=n?'Adicionar look ('+n+(n>1?' peças)':' peça)'):'Selecione uma peça';$('[data-ac-look-add]',l).disabled=!n;}
  $$('[data-ac-look]').forEach(function(l){lookSum(l);l.addEventListener('change',function(){lookSum(l);});});
  function lookAdd(btn){var l=btn.closest('[data-ac-look]'),ids=$$('.ac-look__row',l).filter(function(r){return $('[data-ac-look-item]',r).checked;}).map(function(r){return $('[data-ac-look-size]',r).value;});
    if(!ids.length)return;btn.classList.add('is-busy');var p=Promise.resolve(),ok=0,fail=null;
    ids.forEach(function(id){p=p.then(function(){return addItem(id,1).then(function(){ok++;},function(err){fail=fail||err;});});});
    p.then(function(){btn.classList.remove('is-busy');
      if(!fail){toast('Look adicionado à sacola');}else{toast(ok?ok+' de '+ids.length+' peças entraram na sacola. '+errMsg(fail):errMsg(fail));}
      if(ok)openSheet('ac-bag',btn);});}

  /* ---------- busca instantânea ---------- */
  $$('[data-ac-search]').forEach(function(f){
    var inp=$('input[type=search]',f),out=$('.ac-search__out',f),tm,ctl,idx=-1;
    function close(){out.hidden=true;idx=-1;inp.setAttribute('aria-expanded','false');}
    inp.addEventListener('input',function(){clearTimeout(tm);var q=inp.value.trim();if(q.length<2){close();return;}
      tm=setTimeout(function(){if(ctl)ctl.abort();ctl=window.AbortController?new AbortController():null;var u=f.getAttribute('data-ac-search');
        fetch(u+(u.indexOf('?')>-1?'&':'?')+'search='+encodeURIComponent(q)+'&per_page=6&stock_status=instock',{signal:ctl&&ctl.signal,credentials:'omit'}).then(function(r){return r.json();}).then(function(list){
          list=(list||[]).filter(function(p){return p.is_in_stock!==false;});
          out.innerHTML=list.length?list.map(function(p,i){return '<a role="option" id="ac-so-'+i+'" href="'+esc(p.permalink)+'">'+(p.images&&p.images[0]?'<img src="'+esc(p.images[0].thumbnail)+'" alt="" loading="lazy">':'<span></span>')+'<span><strong>'+esc(p.name)+'</strong></span><small>'+fmt(p.prices)+'</small></a>';}).join('')
            +'<a class="ac-search__all" href="'+esc(f.action)+'?s='+encodeURIComponent(q)+'&post_type=product">Ver todos os resultados</a>':'<p class="ac-empty" style="padding:12px">Nada encontrado para “'+esc(q)+'”.</p>';
          out.hidden=false;inp.setAttribute('aria-expanded','true');idx=-1;}).catch(function(){});},200);});
    inp.addEventListener('keydown',function(e){if(out.hidden)return;var o=$$('a',out);if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();idx=(idx+(e.key==='ArrowDown'?1:-1)+o.length)%o.length;o.forEach(function(a,i){a.setAttribute('aria-selected',i===idx?'true':'false');});inp.setAttribute('aria-activedescendant',o[idx].id||'');}
      else if(e.key==='Enter'&&idx>-1){e.preventDefault();location.href=o[idx].href;}});
    d.addEventListener('click',function(e){if(!f.contains(e.target))close();});
  });

  /* ---------- produto: tamanhos em pílulas sobre o formulário nativo do WooCommerce ---------- */
  $$('table.variations select').forEach(function(se){var opts=$$('option',se).filter(function(o){return o.value;});if(!opts.length||opts.length>14)return;
    var w=d.createElement('div');w.className='ac-vchips';w.setAttribute('role','group');w.setAttribute('aria-label',(se.closest('tr')&&se.closest('tr').querySelector('label')||{}).textContent||'Opções');
    opts.forEach(function(o){var b=d.createElement('button');b.type='button';b.textContent=o.textContent;b.setAttribute('data-v',o.value);b.setAttribute('aria-pressed',se.value===o.value?'true':'false');w.appendChild(b);});
    se.classList.add('ac-has-chips');se.parentNode.insertBefore(w,se);
    /* opção única (ex.: tamanho Único): já vem escolhida, o cliente só adiciona */
    if(opts.length===1&&!se.value)setTimeout(function(){var b=$('button',w);if(b)b.click();},60);});


  /* ---------- favoritos: foto do produto (o plugin não envia imagem; Store API pública, só leitura) ---------- */
  var wl=$('[data-agw-items]'),wlCache={};
  function wlImg(){if(!wl||!api)return;$$('.agw-card',wl).forEach(function(c){if(c.querySelector('.ac-wl-img'))return;var a=$('a[href]',c);if(!a)return;
    var slug=(a.pathname.replace(/\/$/,'').split('/').pop()||'');if(!slug)return;var im=d.createElement('img');im.className='ac-wl-img';im.alt='';im.loading='lazy';c.insertBefore(im,c.firstChild);
    (wlCache[slug]=wlCache[slug]||fetch(api+'products?slug='+encodeURIComponent(slug),{credentials:'omit'}).then(function(r){return r.json();})).then(function(l){var p=l&&l[0];if(p&&p.images&&p.images[0])im.src=p.images[0].thumbnail;else im.remove();}).catch(function(){im.remove();});});}
  if(wl&&window.MutationObserver){new MutationObserver(wlImg).observe(wl,{childList:true});wlImg();}


  /* ---------- produto: adicionar pela Store API (abre a sacola, sem recarregar nem aviso genérico) ---------- */
  d.addEventListener('submit',function(e){var f=e.target;if(!api||!f.matches||!f.matches('form.cart')||f.classList.contains('grouped_form')||f.dataset.acNative)return;
    var vid=f.querySelector('input[name=variation_id]'),btn=f.querySelector('[name=add-to-cart],.single_add_to_cart_button'),id=vid&&+vid.value?vid.value:(btn&&btn.value)||(f.querySelector('input[name=add-to-cart]')||{}).value;
    if(!id||(vid&&!+vid.value))return;e.preventDefault();var q=parseInt((f.querySelector('input.qty')||{}).value,10)||1,b=f.querySelector('.single_add_to_cart_button');if(b)b.classList.add('loading');
    addItem(id,q).then(function(){if(b)b.classList.remove('loading');toast('Adicionado à sacola');openSheet('ac-bag',b);})
      .catch(function(err){if(b)b.classList.remove('loading');if(err&&err.code){toast(errMsg(err));}else{f.dataset.acNative='1';f.submit();}});},true);
  /* aviso de "adicionado ao carrinho" vindo de recarga: vira toast (a sacola já mostra o item) */
  $$('.wc-block-components-notice-banner.is-success,.woocommerce-message').forEach(function(n){if(n.querySelector('a[href*="cart"],a.wc-forward')){toast((n.textContent||'').replace(/Ver carrinho/i,'').trim().slice(0,90)||'Adicionado à sacola');n.remove();}});


  /* ---------- acesso: alterna Entrar / Criar conta (sem JS os dois formulários aparecem) ---------- */
  var au=$('[data-ac-auth-root]');
  function auView(v,focus){if(!au||!au.classList.contains('has-tabs'))return;au.dataset.view=v;$$('.ac-auth__tabs [data-ac-auth]',au).forEach(function(b){b.setAttribute('aria-selected',b.dataset.acAuth===v?'true':'false');});
    $$('[data-ac-auth-alt]',au).forEach(function(p){p.hidden=p.dataset.acAuthAlt!==v;});if(focus){var i=$(v==='login'?'#username':'#reg_email',au);if(i)i.focus();}}
  /* POST para a URL com #criar-conta vira navegação na mesma página no Chrome: ação sem o fragmento */
  if(au)$$('form',au).forEach(function(f){if(!f.getAttribute('action'))f.setAttribute('action',location.href.split('#')[0]);});
  if(au){au.addEventListener('click',function(e){var b=e.target.closest('[data-ac-auth]');if(b){auView(b.dataset.acAuth,true);history.replaceState(null,'',b.dataset.acAuth==='register'?'#criar-conta':location.pathname+location.search);}});
    var er=d.querySelector('.woocommerce-error,.wc-block-components-notice-banner.is-error');
    auView(location.hash==='#criar-conta'||(er&&/registr|cadastr|já está|already/i.test(er.textContent))?'register':'login');}


  /* ---------- cadastro guiado: nome → e-mail → senha (sem JS, ou após erro do servidor, o formulário aparece inteiro) ---------- */
  var rf=au&&$('form.register',au);
  if(rf&&!d.querySelector('.woocommerce-error,.wc-block-components-notice-banner.is-error')){
    var row=function(sel){var i=$(sel,rf);return i?i.closest('.form-row,p'):null;},sub=$('button[name=register]',rf),subRow=sub&&sub.closest('p'),
      S=[{r:row('#reg_ac_first_name'),t:'Seu nome',h:'É assim que vamos te chamar nos pedidos e nas mensagens.'},
         {r:row('#reg_email'),t:'Seu e-mail',h:'Você entra com ele e recebe por ele a confirmação e o rastreio dos pedidos.'},
         {r:row('#reg_password'),t:'Sua senha',h:'Use pelo menos 8 caracteres, misturando letras e números.'}].filter(function(x){return x.r;});
    if(S.length>1&&subRow){
      var last=S[S.length-1];[].slice.call(rf.children).forEach(function(c){if(c===subRow||c.classList.contains('ag-turnstile')||c.classList.contains('ag-turnstile-msg')||c.classList.contains('ac-auth__google')||c.classList.contains('ac-auth__social')||c.classList.contains('ac-auth__or')||c.tagName==='INPUT'||S.some(function(x){return x.r===c;}))return;(last.extra=last.extra||[]).push(c);});
      var bar=d.createElement('div');bar.className='ac-steps';bar.innerHTML='<div class="ac-steps__bar">'+S.map(function(){return '<i></i>';}).join('')+'</div><p class="ac-steps__lbl" aria-live="polite"></p>';
      var hint=d.createElement('p');hint.className='ac-steps__hint';
      var nav=d.createElement('div');nav.className='ac-steps__nav';nav.innerHTML='<button type="button" class="ac-steps__back">Voltar</button><button type="button" class="ac-steps__next">Continuar</button>';
      S[0].r.parentNode.insertBefore(bar,S[0].r);rf.insertBefore(nav,subRow);
      var cur=0,goStep=function(n,focus){cur=n;S.forEach(function(x,i){x.r.hidden=i!==n;(x.extra||[]).forEach(function(c){c.hidden=i!==n;});});
        x=S[n];x.r.after(hint);hint.textContent=x.h;$('.ac-steps__lbl',bar).textContent='Etapa '+(n+1)+' de '+S.length+' · '+x.t;
        $$('.ac-steps__bar i',bar).forEach(function(b,i){b.className=i<=n?'on':'';});
        $$('.ac-auth__google,.ac-auth__social,.ac-auth__or',rf).forEach(function(g){g.hidden=n>0;});
        $('.ac-steps__back',nav).hidden=n===0;$('.ac-steps__next',nav).hidden=n===S.length-1;subRow.hidden=n!==S.length-1;
        if(focus){var i=$('input',x.r);if(i)i.focus();}},x;
      var next=function(){if($('.ac-steps__next',nav).hasAttribute('data-ag-locked'))return;var i=$('input',S[cur].r);if(i&&!i.checkValidity()){i.reportValidity();return;}if(cur<S.length-1)goStep(cur+1,true);};
      $('.ac-steps__next',nav).addEventListener('click',next);$('.ac-steps__back',nav).addEventListener('click',function(){goStep(cur-1,true);});
      rf.addEventListener('keydown',function(e){if(e.key==='Enter'&&cur<S.length-1&&e.target.tagName==='INPUT'){e.preventDefault();next();}});
      // 1.2.0-alpha.15: o medidor de senha do WooCommerce só reage a keyup/change; com preenchimento automático ele surgia no blur,
      // empurrava o botão e o primeiro toque em "Cadastre-se" caía fora. Atualiza o medidor já na digitação/preenchimento.
      var pw=$('#reg_password',rf);if(pw&&window.jQuery)['input','change'].forEach(function(t){pw.addEventListener(t,function(){window.jQuery(pw).trigger('keyup');});}); // digitação, colagem e preenchimento automático (alpha.16: também change)
      goStep(0,false);rf.classList.add('is-guided');d.dispatchEvent(new CustomEvent('agm:steps'));}
  }

  /* rastreio: exemplos curtos no lugar dos textos longos do WooCommerce */
  (function(){var a=$('.ac-track #orderid'),b=$('.ac-track #order_email');if(a)a.placeholder='Ex.: 1234';if(b)b.placeholder='voce@email.com';})();
  /* ---------- estado inicial ---------- */
  if(bag){bag.setAttribute('data-shop',($('.ac-hdr__logo')||{}).href||'/');}
  if(window.jQuery)jQuery(d.body).on('added_to_cart removed_from_cart',function(){if(api)store('cart').then(renderCart).catch(function(){});});

  /* 1.2.0-alpha.9 — carrossel de campanhas: troca a cada N s, pausa com mouse/foco/aba oculta, sem auto com movimento reduzido. */
  $$('[data-ac-rotator]').forEach(function(root){
    var slides=$$('[data-ac-slide]',root),dots=$$('[data-ac-dot]',root),i=0,timer=null,ms=(parseInt(root.getAttribute('data-interval'),10)||6)*1000;
    if(slides.length<2)return;
    function show(n){slides[i].hidden=true;slides[i].classList.remove('is-in');i=(n+slides.length)%slides.length;slides[i].hidden=false;slides[i].classList.add('is-in');dots.forEach(function(b,k){b.setAttribute('aria-current',k===i?'true':'false');});}
    function stop(){if(timer){clearInterval(timer);timer=null;}}
    function play(){stop();if(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)return;timer=setInterval(function(){if(!d.hidden)show(i+1);},ms);}
    dots.forEach(function(b){b.addEventListener('click',function(){show(parseInt(b.getAttribute('data-ac-dot'),10));play();});});
    root.addEventListener('mouseenter',stop);root.addEventListener('mouseleave',play);root.addEventListener('focusin',stop);root.addEventListener('focusout',play);
    play();
  });
  d.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-ac-copy]');if(!b)return;var v=b.getAttribute('data-ac-copy'),old=b.textContent;
    var done=function(){b.textContent='Copiado';setTimeout(function(){b.textContent=old;},1800);};
    if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(v).then(done,function(){});else{var t=d.createElement('textarea');t.value=v;d.body.appendChild(t);t.select();try{d.execCommand('copy');done();}catch(x){}t.remove();}});

  /* 1.2.0-alpha.10 — skeleton por item: cada imagem de conteúdo brilha no próprio espaço até carregar (inclui o lazy-load do LiteSpeed, que troca o src). */
  (function(){
    var SEL='.ac-card__img,.ac-image,.ac-look__photo,.ac-qv__img,.ac-store__img,.ac-tile__img,.ac-banner__img,.ac-hero__art img,.ac-social__grid img';
    function ok(i){return i.complete&&i.naturalWidth>1&&(i.currentSrc||i.src||'').indexOf('data:')!==0;}
    function mark(i){if(ok(i))i.classList.add('is-ld');}
    d.documentElement.classList.add('ac-js');
    $$(SEL).forEach(mark);
    d.addEventListener('load',function(e){var t=e.target;if(t&&t.tagName==='IMG'&&t.matches&&t.matches(SEL))mark(t);},true);
    d.addEventListener('error',function(e){var t=e.target;if(t&&t.tagName==='IMG'&&(t.src||'').indexOf('data:')!==0)t.classList.add('is-ld');},true);
    setTimeout(function(){$$(SEL).forEach(function(i){if((i.src||'').indexOf('data:')!==0)i.classList.add('is-ld');});},8000); // nunca deixa imagem invisível
  })();

  /* 1.2.0-alpha.12 — fluxo: quantidade com −/+ e atualização automática do carrinho (o WooCommerce recalcula preços e frete no servidor). */
  if(d.body.classList.contains('ac-flow')){
    var upd=null;
    function qtyBtns(){$$('#ac-main .quantity').forEach(function(q){if(q.querySelector('.ac-qty-btn'))return;var i=q.querySelector('input.qty');if(!i||i.type==='hidden')return;
      var mk=function(t,l,s){var b=d.createElement('button');b.type='button';b.className='ac-qty-btn';b.textContent=t;b.setAttribute('aria-label',l);b.addEventListener('click',function(){var st=parseFloat(i.step)||1,mn=i.min!==''?parseFloat(i.min):0,mx=i.max!==''?parseFloat(i.max):Infinity,v=(parseFloat(i.value)||0)+s*st;v=Math.max(mn,Math.min(mx,v));if(String(v)!==i.value){i.value=v;i.dispatchEvent(new Event('input',{bubbles:true}));i.dispatchEvent(new Event('change',{bubbles:true}));}});return b;};
      q.insertBefore(mk('−','Diminuir quantidade',-1),i);q.appendChild(mk('+','Aumentar quantidade',1));});}
    qtyBtns();if(window.jQuery)jQuery(d.body).on('updated_wc_div updated_cart_totals',qtyBtns);
    d.addEventListener('change',function(e){if(!e.target.matches||!e.target.matches('.woocommerce-cart-form input.qty'))return;clearTimeout(upd);upd=setTimeout(function(){var b=$('.woocommerce-cart-form [name=update_cart]');if(b){b.disabled=false;b.click();}},700);});
  }
})();
/* 1.2.0-alpha.16 (MUNDO-130): "Resumo do pedido" no celular ganha um × no topo. O botão usa data-flyout-close, tratado pelo próprio
   Fluid Checkout (mesmo fechamento do "Continuar"); toque fora fecha (ver pointerdown abaixo) e Esc também. Ao fechar, o foco volta
   ao botão que abriu. O cabeçalho pode ser recriado pelos fragmentos do checkout, então o botão é reposto em updated_checkout. */
(function(){var d=document;
  function ensure(){var h=d.querySelector('.fc-checkout-order-review__head');if(!h||h.querySelector('.ac-co-close'))return;
    var b=d.createElement('button');b.type='button';b.className='ac-co-close';b.setAttribute('data-flyout-close','');b.setAttribute('aria-label','Fechar resumo do pedido');
    b.innerHTML='<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';h.appendChild(b);}
  function init(){var r=d.querySelector('.fc-checkout-order-review');if(!r)return;ensure();
    var was=r.classList.contains('is-open');new MutationObserver(function(){var now=r.classList.contains('is-open');
      if(now&&!was){ensure();var c=r.querySelector('.ac-co-close');if(c&&getComputedStyle(c).display!=='none')setTimeout(function(){c.focus({preventScroll:true});},60);}
      if(!now&&was){var o=d.querySelector('.ac-co-sum');if(o&&getComputedStyle(o).display!=='none')o.focus({preventScroll:true});}
      was=now;}).observe(r,{attributes:true,attributeFilter:['class']});
    // Toque fora: o Fluid deixa inert tudo fora da gaveta, inclusive a própria .flyout-overlay, então o toque cai no body/html.
    d.addEventListener('pointerdown',function(e){if(!r.classList.contains('is-open')||r.contains(e.target))return;var c=r.querySelector('.ac-co-close');
      if(c&&getComputedStyle(c).display!=='none'){e.preventDefault();c.click();}},true);
    if(window.jQuery)jQuery(d.body).on('updated_checkout',ensure);}
  d.readyState==='loading'?d.addEventListener('DOMContentLoaded',init):init();
})();
