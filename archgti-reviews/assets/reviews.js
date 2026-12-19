(() => {
  // Preserve the REST route separately from endpoint query parameters (plain and pretty permalinks).
  const endpoint = path => {
    const url = new URL(AGR.api, location.href), at = path.indexOf('?');
    const route = at < 0 ? path : path.slice(0, at);
    if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + '/' + route);
    else url.pathname = url.pathname.replace(/\/$/, '') + '/' + route;
    if (at >= 0) for (const [key, value] of new URLSearchParams(path.slice(at + 1))) if (key !== 'rest_route') url.searchParams.append(key, value);
    return url;
  };

  const token=new URLSearchParams(location.hash.slice(1)).get('token')||new URL(location.href).searchParams.get('agr_review')||'';
  const labels={product:'Produto',service:'Atendimento',delivery:'Entrega',packaging:'Embalagem',overall:'Experiência geral'};
  function field(form,label,name,type='text') {const l=document.createElement('label');l.textContent=label;const e=document.createElement(type==='textarea'?'textarea':'input');e.name=name;if(type!=='textarea')e.type=type;e.required=true;if(type==='number'){e.min=1;e.max=5;}l.append(e);form.append(l);return e;}
  async function call(root,path,data) {
    const r=await fetch(endpoint(path+(data?'':'?order_id='+encodeURIComponent(root.dataset.agrOrder))),{method:data?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:{...(AGR.nonce?{'X-WP-Nonce':AGR.nonce}:{}),'X-AGR-Token':token},...(data?{body:data}:{})});const d=await r.json();if(!r.ok)throw Error(d.message||'Falha ao enviar.');return d;
  }
  document.querySelectorAll('[data-agr-order]').forEach(async root=>{
    const status=root.querySelector('[data-agr-status]'),host=root.querySelector('[data-agr-forms]');
    try {
      const context=await call(root,'context');
      (context.photo_consents||[]).forEach(id=>{const b=document.createElement('button');b.type='button';b.textContent='Retirar autorização e remover fotos da avaliação #'+id;b.onclick=async()=>{try{const data=new FormData();data.set('order_id',root.dataset.agrOrder);data.set('comment_id',id);await call(root,'photos/revoke',data);b.remove();status.textContent='Autorização retirada e fotos removidas.';}catch(e){status.textContent=e.message;}};host.append(b);});
      const review=document.createElement('form');review.innerHTML='<h2>Avaliação pública do produto</h2><p>O comentário será submetido à moderação, qualquer que seja a nota.</p>';
      const l=document.createElement('label');l.textContent='Produto';const products=document.createElement('select');products.name='product_id';context.products.filter(p=>!(context.reviewed_product_ids||[]).includes(p.id)).forEach(p=>products.add(new Option(p.name,p.id)));l.append(products);review.append(l);
      field(review,'Nota (1 a 5)','rating','number');field(review,'Comentário público','comment','textarea').maxLength=10000;
      const photos=field(review,'Fotos opcionais (até 3, JPEG/PNG/WebP, 1 MiB cada)','photos[]','file');photos.required=false;photos.multiple=true;photos.accept='image/jpeg,image/png,image/webp';
      const consent=field(review,'Autorizo a publicação destas fotos junto da avaliação','photo_consent','checkbox');consent.value='yes';consent.required=false;
      const send=document.createElement('button');send.textContent='Enviar avaliação pública';review.append(send);if(products.options.length)host.append(review);else host.append(Object.assign(document.createElement('p'),{textContent:'As avaliações deste pedido já foram recebidas.'}));
      const bind=(form,path)=>form.addEventListener('submit',async e=>{e.preventDefault();const b=form.querySelector('button');b.disabled=true;try{const data=new FormData(form);data.set('order_id',root.dataset.agrOrder);const d=await call(root,path,data);status.textContent=d.message;form.replaceChildren(Object.assign(document.createElement('p'),{textContent:d.message}));}catch(err){status.textContent=err.message;b.disabled=false;}});
      bind(review,'review');
      if(!context.survey_completed){const survey=document.createElement('form');survey.innerHTML='<h2>Pesquisa privada do pedido</h2><p>Estas respostas são destinadas à equipe da loja e não serão publicadas como avaliação de produto.</p>';
        Object.entries(labels).forEach(([name,label])=>field(survey,label+' (1 a 5)',name,'number'));
        const label=document.createElement('label');label.textContent='Você recomenda a loja?';const rec=document.createElement('select');rec.name='recommend';rec.add(new Option('Sim','1'));rec.add(new Option('Não','0'));label.append(rec);survey.append(label);
        field(survey,'Comentário privado ou reclamação','feedback','textarea').required=false;const b=document.createElement('button');b.textContent='Enviar pesquisa privada';survey.append(b);if(new URL(location.href).searchParams.get('agr_kind')==='order')host.prepend(survey);else host.append(survey);bind(survey,'survey');}
      status.textContent='';
    }catch(e){status.textContent=e.message;}
  });
})();
