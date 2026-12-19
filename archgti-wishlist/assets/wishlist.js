(() => {
  // Preserve the REST route separately from endpoint query parameters (plain and pretty permalinks).
  const endpoint = path => {
    const url = new URL(AGW.api, location.href), at = path.indexOf('?');
    const route = at < 0 ? path : path.slice(0, at);
    if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + '/' + route);
    else url.pathname = url.pathname.replace(/\/$/, '') + '/' + route;
    if (at >= 0) for (const [key, value] of new URLSearchParams(path.slice(at + 1))) if (key !== 'rest_route') url.searchParams.append(key, value);
    return url;
  };

  let session, activeList = 0, itemPage = 1;
  const q = (s, r = document) => r.querySelector(s);
  const status = (root, text) => { const e = q('[data-agw-status]', root); if (e) e.textContent = text; };
  const start = () => session ||= fetch(endpoint('session'), {credentials: 'same-origin', cache: 'no-store', headers: AGW.nonce ? {'X-WP-Nonce': AGW.nonce} : {}}).then(async r => {const d = await r.json(); if (!r.ok) throw Error(d.message); return d;}).catch(e => {session=null; throw e;});
  async function call(path, data) {
    const s = await start();
    const r = await fetch(endpoint(path), {method: data ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type':'application/json',...(AGW.nonce?{'X-WP-Nonce':AGW.nonce}:{}),'X-AGW-CSRF':s.csrf}, ...(data ? {body:JSON.stringify(data)} : {})});
    const body = await r.json(); if (!r.ok) throw Error(body.message || 'Falha ao carregar favoritos.'); return body;
  }
  // Estado "salvo" vem do servidor: o HTML pode estar em cache de página. Visitante que nunca salvou
  // neste navegador não gera requisição nem cookie.
  const flag = 'agw-has-saved';
  const remember = () => { try { localStorage.setItem(flag, '1'); } catch (e) {} };
  const known = () => { try { return localStorage.getItem(flag) === '1'; } catch (e) { return false; } };
  let saved = new Set();
  function paint(b) {
    const on = saved.has(+b.dataset.agwAdd);
    b.classList.toggle('is-saved', on);
    if (on) b.setAttribute('aria-pressed', 'true'); else b.removeAttribute('aria-pressed');
    if (b.closest('.agw-icon')) return;
    b.dataset.agwText ||= b.textContent;
    b.textContent = on ? 'Salvo para depois' : b.dataset.agwText;
  }
  const paintAll = () => document.querySelectorAll('[data-agw-add]').forEach(paint);
  async function restore() {
    if (!document.querySelector('[data-agw-add]') || !(AGW.nonce || known())) return;
    try {
      const r = await fetch(endpoint('saved'), {credentials: 'same-origin', cache: 'no-store', headers: AGW.nonce ? {'X-WP-Nonce': AGW.nonce} : {}});
      if (!r.ok) return;
      saved = new Set((await r.json()).product_ids); paintAll();
    } catch (e) {} // Sem estado restaurado os botões seguem funcionando.
  }
  async function load(root) {
    const token = new URL(location.href).searchParams.get('agw_share');
    try {
      const data = token ? await call('shared/' + encodeURIComponent(token)+'?page='+itemPage) : await call('list?list_id='+activeList+'&page='+itemPage);
      const items=q('[data-agw-items]',root), tools=q('[data-agw-tools]',root); items.replaceChildren(); tools.replaceChildren();
      if (!token) {
        activeList=data.list_id;
        if (data.items.length) remember();
        if (data.lists.length) {
          const select=document.createElement('select'); select.setAttribute('aria-label','Lista de favoritos');
          data.lists.forEach(l=>{const o=new Option(l.title,l.id);o.selected=+l.id===activeList;select.add(o);});
          select.onchange=()=>{activeList=+select.value;itemPage=1;load(root);};tools.append(select);
        }
        const ti=(await start()).ti_list;if(ti){const claim=document.createElement('button');claim.textContent='Recuperar favoritos anteriores deste navegador';claim.onclick=async()=>{claim.disabled=true;try{const d=await call('claim-ti',{source_id:ti});remember();activeList=d.list_id;itemPage=1;load(root);}catch(e){claim.disabled=false;status(root,e.message);}};tools.append(claim);}
        const share=document.createElement('button');share.textContent='Criar novo link de compartilhamento';
        share.onclick=async()=>{try{const d=await call('share',{list_id:activeList,enabled:true});const input=document.createElement('input');input.readOnly=true;input.value=d.url;input.setAttribute('aria-label','Link compartilhado');tools.append(input);input.select();status(root,'Qualquer pessoa com este link pode ver os produtos.');}catch(e){status(root,e.message);}};tools.append(share);
        const revoke=document.createElement('button');revoke.textContent='Desativar compartilhamento';revoke.onclick=async()=>{try{await call('share',{list_id:activeList,enabled:false});load(root);}catch(e){status(root,e.message);}};tools.append(revoke);
      }
      data.items.forEach(item=>{
        const card=document.createElement('article');card.className='agw-card';const a=document.createElement('a');a.textContent=item.name;if(item.url)a.href=item.url;
        const price=document.createElement('div');price.innerHTML=item.price_html;const stock=document.createElement('p');stock.textContent=item.available?'Disponível':(item.discontinued?'Esgotado · sem reposição':'Indisponível');
        const cart=document.createElement('div');cart.innerHTML=item.cart_html;card.append(a,price,stock,cart);if(item.interest_url){const interest=document.createElement('a');interest.href=item.interest_url;interest.textContent='Escolher avisos deste produto';card.append(interest);}
        if(!token){
          const prefs=document.createElement('form');const title=document.createElement('p');title.textContent='Avisos para o e-mail da sua conta (adesão opcional)';prefs.append(title);
          ['price_drop',...(item.restock_enabled?['restock']:[])].forEach(type=>{const label=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.name=type;input.checked=!!item.alerts?.[type];label.append(input,document.createTextNode(type==='price_drop'?' Avisar queda de preço':' Avisar reposição'));prefs.append(label);});
          const save=document.createElement('button');save.textContent='Salvar avisos';prefs.append(save);prefs.onsubmit=async e=>{e.preventDefault();save.disabled=true;try{await call('alerts',{item_id:item.item_id,price_drop:prefs.elements.price_drop.checked,restock:prefs.elements.restock?.checked||false});status(root,'Preferências salvas. Salvar favoritos não autoriza avisos.');}catch(err){status(root,err.message);}finally{save.disabled=false;}};if(!item.restock_enabled){const note=document.createElement('p');note.textContent='Esta loja não trabalha com reposição. Seus favoritos e compras anteriores são preservados.';prefs.append(note);}card.append(prefs);
          const remove=document.createElement('button');remove.textContent='Remover dos favoritos';remove.onclick=async()=>{try{await call('list',{...item,list_id:activeList,action:'remove'});load(root);}catch(e){status(root,e.message);}};card.append(remove);}items.append(card);
      });if(itemPage>1){const prev=document.createElement('button');prev.textContent='Página anterior';prev.onclick=()=>{itemPage--;load(root);};tools.append(prev);}if(itemPage*50<data.total){const next=document.createElement('button');next.textContent='Próxima página';next.onclick=()=>{itemPage++;load(root);};tools.append(next);}status(root,data.items.length?'': 'Sua lista está vazia.');
    }catch(e){status(root,e.message);}
  }
  document.addEventListener('click',async e=>{
    const b=e.target.closest('[data-agw-add]');if(!b)return;e.preventDefault();b.disabled=true;const root=b.closest('.agw');
    try{const variation=+(q('form.variations_form input[name="variation_id"]')?.value||0);await call('list',{product_id:+b.dataset.agwAdd,variation_id:variation,action:'add'});status(root,'Guardado! Você encontra nos seus favoritos.');remember();saved.add(+b.dataset.agwAdd);paintAll();
      if(window.ModalAPI)window.ModalAPI.create({id:'agw-saved',title:'Favoritos',body:'<p>Guardado! Você encontra nos seus favoritos.</p>'});
    }catch(err){status(root,err.message);
      if(root.classList.contains('agw-icon')&&window.ModalAPI)window.ModalAPI.create({id:'agw-failed',title:'Favoritos',body:'<p>Não foi possível salvar o produto. Tente novamente.</p>'});
    }finally{b.disabled=false;}
  });
  document.querySelectorAll('[data-agw-list]').forEach(load);
  restore();
  // Cards trocados por AJAX (filtros, paginação) são repintados a partir do que já foi carregado.
  window.jQuery?.(document).on('ajaxComplete', () => { if (saved.size) paintAll(); });
})();
