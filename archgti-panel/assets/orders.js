(async()=>{'use strict';const A=window.ArchPanel;if(!A)return;const {el,field,select,api,money,route,badge,feedback,confirmation,watch,markDirty,pager,skeleton,disclosure,stickyActions,cfg}=A;const id=Number(new URL(location.href).searchParams.get('id'));
function nativeLink(url,label,section){
 const target=new URL(url);
 if(section)target.searchParams.set('section',section);
 return el('a',{href:target.href,class:'ap-button ap-secondary'},label);
}
const list=document.querySelector('[data-ap-orders]');if(list){const filters=document.querySelector('[data-ap-order-filters]');let page=1,controller;
function readURL(){const q=new URL(location.href).searchParams;for(const key of ['search','status','after','before','payment_method']){const input=filters.elements[key];input.value=q.get(key)??(key==='status'?'any':'');if(key==='status'&&!input.value)input.value='any';}page=Math.max(1,Number(q.get('p'))||1);}
async function load(push=false){controller?.abort();controller=new AbortController();skeleton(list,'Carregando pedidos…');const query=new URLSearchParams(new FormData(filters));query.set('page',page);if(push){const url=new URL(location.href);for(const[key,value]of query)url.searchParams.set(key==='page'?'p':key,value);history.pushState({apOrders:true},'',url);}try{const {data}=await api('orders?'+query,{signal:controller.signal});const card=el('section',{class:'ap-card ap-list-card'});if(!data.items.length)card.append(el('div',{class:'ap-empty'},'Nenhum pedido encontrado. Ajuste os filtros.'));else{const table=el('table',{class:'ap-data-table ap-responsive-table'}),thead=el('thead'),tr=el('tr');['Pedido','Cliente','Data','Status','Pagamento','Total'].forEach(label=>tr.append(el('th',{scope:'col'},label)));thead.append(tr);table.append(thead);const tbody=el('tbody');for(const item of data.items){const row=el('tr'),number=el('td',{'data-label':'Pedido'});number.append(el('a',{href:item.url},'#'+item.number));row.append(number,el('td',{'data-label':'Cliente'},item.customer||'Visitante'),el('td',{'data-label':'Data'},item.date_display||'—'));const status=el('td',{'data-label':'Status'},badge(item.status_label,item.status));row.append(status,el('td',{'data-label':'Pagamento'},item.payment_method||'—'),el('td',{'data-label':'Total'},money(item.total,item.currency)));tbody.append(row);}table.append(tbody);card.append(table);}list.dataset.loaded='true';list.replaceChildren(card,pager(data.page,data.pages,data.total,n=>{page=n;load(true);A.scrollTop();}));feedback('Pedidos atualizados.');}catch(e){if(e.name!=='AbortError'){if(list.dataset.loaded!=='true')list.replaceChildren(el('section',{class:'ap-card ap-empty'},'A listagem está indisponível. Use Filtrar para tentar novamente.'));feedback(e.message,true);}}finally{list.setAttribute('aria-busy','false');list.classList.remove('ap-refreshing');}}
filters.addEventListener('submit',e=>{e.preventDefault();page=1;load(true);});window.addEventListener('popstate',()=>{readURL();load();});readURL();await load();}
const detail=document.querySelector('[data-ap-order-detail]');if(detail){let order,notesController;
async function loadNotes(target){notesController?.abort();notesController=new AbortController();skeleton(target,'Carregando histórico…','notes');try{const {data}=await api('orders/'+id+'/notes',{signal:notesController.signal});target.replaceChildren();for(const n of data)target.append(el('article',{class:'ap-order-note'},el('p',{},n.content),el('small',{class:'ap-muted'},`${n.date} · ${n.author||'Sistema'}${n.customer?' · Nota ao cliente':''}`)));if(!data.length)target.append(el('p',{class:'ap-muted'},'Nenhuma nota registrada.'));target.dataset.loaded='true';}catch(e){if(e.name==='AbortError')return;const retry=el('button',{type:'button',class:'ap-button ap-secondary'},'Tentar carregar histórico');retry.addEventListener('click',()=>loadNotes(target));target.replaceChildren(el('p',{class:'ap-error',role:'alert'},e.message),retry);}finally{target.setAttribute('aria-busy','false');target.classList.remove('ap-refreshing');}}
function address(title,data){const card=el('section',{class:'ap-card'});card.append(el('h2',{},title));const parts=[`${data.first_name||''} ${data.last_name||''}`.trim(),data.company,data.address_1,data.address_2,[data.city,data.state,data.postcode].filter(Boolean).join(' · '),data.country,data.email,data.phone].filter(Boolean);if(!parts.length)card.append(el('p',{class:'ap-muted'},'Nenhum dado informado.'));else for(const text of parts)card.append(el('p',{class:'ap-address-line'},text));return card;}
async function load(){skeleton(detail,'Carregando pedido…');try{order=(await api('orders/'+id)).data;document.querySelector('.ap-page-heading h1').textContent='Pedido #'+order.number;const grid=el('div',{class:'ap-detail-grid'}),main=el('div',{class:'ap-detail-main'}),side=el('div',{class:'ap-detail-side'}),items=el('section',{class:'ap-card'});items.append(el('h2',{},'Itens do pedido'));for(const item of order.items){const row=el('div',{class:'ap-order-item'},el('div',{},el('strong',{},item.name),el('small',{class:'ap-muted'},`Quantidade: ${item.quantity}`)),el('b',{},money(item.total,order.currency)));items.append(row);}main.append(items);
const payment=el('section',{class:'ap-card'});payment.append(el('h2',{},'Totais e pagamento'));for(const [label,value]of [['Desconto',order.discount],['Frete',order.shipping_total],['Impostos',order.tax],['Total',order.total],['Reembolso registrado no WooCommerce',order.refunded]])payment.append(el('div',{class:'ap-total-row'},el('span',{},label),el('strong',{},money(value,order.currency))));payment.append(el('p',{},order.payment_method||'Método não informado'),el('p',{'data-ap-payment-confirmation':'',role:'status'},order.payment_confirmation?.label||'Confirmação de pagamento indisponível'),el('p',{class:'ap-muted','data-ap-payment-freshness':''},order.payment_confirmation?.freshness_label||'Atualidade da evidência não informada.'),el('p',{class:'ap-muted'},order.paid?'Data de pagamento no WooCommerce: '+order.paid:'Sem data de pagamento no WooCommerce.'),el('p',{class:'ap-muted'},'O status do pedido e a data no WooCommerce não comprovam a confirmação do pagamento.'));const financial=order.payment_confirmation,refund=financial?.refund;if(financial)payment.append(el('p',{'data-ap-payment-history':''},financial.historical_label));if(refund){payment.append(el('p',{'data-ap-refund-status':''},'Situação do reembolso: '+refund.label));for(const [label,value]of [['Reembolso na evidência financeira',refund.provider_amount_minor],['Líquido retido conforme evidência vigente',refund.net_retained_minor]])payment.append(el('div',{class:'ap-total-row'},el('span',{},label),el('strong',{},value===null?'Não determinado':money(value/100,order.currency))));if(refund.disagreement)payment.append(el('p',{class:'ap-muted'},'O WooCommerce e a evidência financeira registram valores de reembolso diferentes. Os registros não são somados.'));}payment.append(nativeLink(order.native_url+'#archpanel-financial-attestation','Atestação manual de recebimento','actions'));if(order.transaction)payment.append(el('p',{class:'ap-muted'},'Transação: '+order.transaction));const more=el('details',{class:'ap-disclosure ap-payment-more'},el('summary',{},'Mais detalhes do pagamento'));for(const node of [...payment.querySelectorAll('[data-ap-payment-freshness],[data-ap-payment-history],[data-ap-refund-status],[data-ap-refund-status]~.ap-total-row')])more.append(node);if(order.transaction)more.append(payment.lastChild);if(more.children.length>1)payment.append(more);main.append(payment);
const shipping=el('section',{class:'ap-card'});shipping.append(el('h2',{},'Entrega e documentos fiscais'));for(const method of order.shipping)shipping.append(el('p',{},method.method+' · '+money(method.total,order.currency)));for(const document of order.documents)if(document.url)shipping.append(nativeLink(document.url,'Abrir '+document.label));shipping.append(el('p',{class:'ap-muted'},order.fiscal_available?'Upload, envio fiscal e ações das transportadoras usam os controles originais das integrações.':'Ações de frete e integrações estão disponíveis no editor completo.'),nativeLink(order.native_url,'Endereços e dados fiscais','details'),nativeLink(order.native_url,'Integrações do pedido','integrations'));main.append(shipping);
const notes=el('section',{class:'ap-card'});notes.append(el('h2',{},'Notas e histórico'));const draft=detail.querySelector('textarea[name=note]')?.value||'';const noteForm=el('form',{class:'ap-stack'}),note=el('textarea',{name:'note',rows:3,maxlength:2000,required:true,value:draft}),submit=el('button',{class:'ap-button',type:'submit'},'Adicionar nota interna');noteForm.append(el('label',{class:'ap-field'},el('span',{},'Nota interna'),note),submit);watch(noteForm);noteForm.addEventListener('submit',async e=>{e.preventDefault();submit.disabled=true;note.readOnly=true;try{await api('orders/'+id,{method:'POST',body:{note:note.value,revision:order.revision},token:noteForm.dataset.token||(noteForm.dataset.token=crypto.randomUUID())});note.value='';delete noteForm.dataset.token;markDirty(false);feedback('Nota interna adicionada.');await load();}catch(err){feedback(err.message,true);}finally{submit.disabled=false;note.readOnly=false;}});notes.append(noteForm);const noteList=el('div',{'data-ap-order-notes':'','aria-label':'Histórico do pedido','aria-busy':'true'});notes.append(noteList);loadNotes(noteList);notes.append(el('p',{class:'ap-muted'},'Exibindo até 30 notas recentes.'),nativeLink(order.native_url,'Histórico completo','notes'));main.append(notes);
const status=el('section',{class:'ap-card'});status.append(el('h2',{},'Atendimento'),badge(order.status_label,order.status),el('p',{class:'ap-muted'},'Criado em '+order.created));if(order.transitions.length){const form=el('form',{class:'ap-stack'}),choice=select('Alterar status','status',[{value:'',label:'Selecione um status'},...order.transitions]),save=el('button',{class:'ap-button',type:'submit'},'Atualizar status');choice.querySelector('select').required=true;form.append(choice,save);form.addEventListener('submit',async e=>{e.preventDefault();const selected=form.elements.status.value,label=form.elements.status.selectedOptions[0].textContent;if(!await confirmation('Alterar status do pedido?',`Pedido #${order.number}: ${order.status_label} → ${label}. O WooCommerce poderá atualizar estoque e disparar as notificações configuradas.`))return;save.disabled=true;try{await api('orders/'+id,{method:'POST',body:{status:selected,revision:order.revision,confirm:true},token:crypto.randomUUID()});feedback('Status atualizado pelo WooCommerce.');await load();}catch(err){feedback(err.message,true);}finally{save.disabled=false;}});status.append(form);}else status.append(el('p',{class:'ap-muted'},'Ações adicionais exigem o editor completo.'));status.append(nativeLink(order.native_url,'Editar pedido'),nativeLink(order.native_url,'Ações e pagamento','actions'));side.append(status,address('Cobrança',order.billing),address('Endereço de entrega',order.shipping_address));grid.append(main,side);detail.replaceChildren(grid);detail.dataset.loaded='true';feedback('Pedido carregado. O histórico é atualizado separadamente.');}catch(e){if(detail.dataset.loaded!=='true')detail.replaceChildren(el('section',{class:'ap-card'},'O pedido está indisponível para esta conta.'));feedback(e.message,true);}finally{detail.setAttribute('aria-busy','false');detail.classList.remove('ap-refreshing');}}
await load();}
const create=document.querySelector('[data-ap-order-create]');if(create){const form=el('form',{class:'ap-form-card ap-stack'}),query=el('input',{type:'search',placeholder:'Buscar produto',maxlength:100}),results=el('div',{class:'ap-product-lookup',role:'status'}),lines=el('div',{class:'ap-order-lines'}),searchButton=el('button',{type:'button',class:'ap-button ap-secondary'},'Buscar'),submit=el('button',{type:'submit',class:'ap-button'},'Criar pedido pendente');let items=[];
function renderLines(){lines.replaceChildren();for(const item of items){const qty=el('input',{type:'number',min:1,max:999,value:item.quantity,'aria-label':'Quantidade de '+item.name}),remove=el('button',{type:'button',class:'ap-button ap-secondary'},'Remover');qty.required=true;qty.addEventListener('change',()=>{item.quantity=Number(qty.value);markDirty(true);});remove.addEventListener('click',()=>{items=items.filter(x=>x!==item);renderLines();markDirty(true);});lines.append(el('div',{class:'ap-manual-line'},el('span',{},item.name),qty,remove));}}
let lookupController;
function choose(product, variation, label) {
 const variationID = variation?.id || 0;
 const existing = items.find(item => item.product_id === product.id && item.variation_id === variationID);
 if (existing) {
  if (existing.quantity === 999) { feedback('Limite de 999 unidades por item.', true); return; }
  existing.quantity++;
 } else {
  items.push({ product_id: product.id, variation_id: variationID, name: label, quantity: 1 });
 }
 renderLines();
 markDirty(true);
 results.replaceChildren();
 query.focus();
}
async function loadVariations(product, page = 1) {
 lookupController?.abort();
 lookupController = new AbortController();
 const { signal } = lookupController;
 results.replaceChildren(el('p', { class: 'ap-muted' }, 'Carregando variações…'));
 try {
  const { data, headers } = await api('products/' + product.id + '/variations?status=publish&per_page=20&page=' + page + '&_fields=id,sku,price,attributes', { native: true, signal });
  const back = el('button', { type: 'button', class: 'ap-button ap-secondary' }, 'Voltar aos produtos');
  back.addEventListener('click', searchProducts);
  results.replaceChildren(el('strong', {}, product.name), back);
  for (const variation of data) {
   const options = variation.attributes.map(attribute => attribute.name + ' — ' + (attribute.option || 'Qualquer opção')).join(', ');
   const label = options || variation.sku || 'Variação #' + variation.id;
   const add = el('button', { type: 'button', class: 'ap-lookup-item' }, label + ' · ' + money(variation.price));
   add.addEventListener('click', () => choose(product, variation, product.name + ' · ' + label));
   results.append(add);
  }
  if (!data.length) results.append(el('p', {}, 'Nenhuma variação disponível.'));
  const pages = Number(headers.get('X-WP-TotalPages')) || 1;
  if (pages > 1) results.append(pager(page, pages, Number(headers.get('X-WP-Total')), next => loadVariations(product, next)));
 } catch (error) {
  if (error.name !== 'AbortError') results.textContent = error.message;
 }
}
async function searchProducts() {
 lookupController?.abort();
 lookupController = new AbortController();
 const { signal } = lookupController;
 searchButton.disabled = true;
 results.textContent = 'Buscando…';
 try {
  const { data } = await api('products?per_page=10&status=publish&_fields=id,name,type,price&search=' + encodeURIComponent(query.value), { native: true, signal });
  results.replaceChildren();
  for (const product of data) {
   if (!['simple', 'variable'].includes(product.type)) continue;
   const variable = product.type === 'variable';
   const add = el('button', { type: 'button', class: 'ap-lookup-item' }, product.name + (variable ? ' · Escolher variação' : ' · ' + money(product.price)));
   add.addEventListener('click', () => variable ? loadVariations(product) : choose(product, null, product.name));
   results.append(add);
  }
  if (!results.childElementCount) results.textContent = 'Nenhum produto simples ou variável encontrado.';
 } catch (error) {
  if (error.name !== 'AbortError') results.textContent = error.message;
 } finally {
  if (!signal.aborted) searchButton.disabled = false;
 }
}
searchButton.addEventListener('click', searchProducts);
query.addEventListener('keydown', event => {
 if (event.key !== 'Enter') return;
 event.preventDefault();
 searchProducts();
});
const products=el('section',{class:'ap-card ap-stack'},el('h2',{},'Produtos'),
 el('div',{class:'ap-search-row'},el('label',{class:'ap-field'},el('span',{},'Produto'),query),searchButton),results,lines);
form.append(products,disclosure('Cliente',field('Nome','first_name'),field('Sobrenome','last_name'),
 field('E-mail','email','email'),field('Telefone','phone','tel')),stickyActions(submit));
watch(form);form.addEventListener('submit',async e=>{e.preventDefault();if(!items.length){feedback('Adicione ao menos um produto.',true);return;}if(!await confirmation('Criar pedido manual?',`Criar pedido pendente com ${items.length} item(ns)? Preços e totais serão calculados pelo WooCommerce. As notificações seguem a configuração da loja.`))return;submit.disabled=true;try{const billing={};for(const key of ['first_name','last_name','email','phone'])if(form.elements[key].value)billing[key]=form.elements[key].value;const {data}=await api('orders',{method:'POST',body:{line_items:items.map(({product_id,variation_id,quantity})=>variation_id?{product_id,variation_id,quantity}:{product_id,quantity}),billing,confirm:true},token:form.dataset.token||(form.dataset.token=crypto.randomUUID())});markDirty(false);location.href=route('order',{id:data.id});}catch(err){feedback(err.message,true);submit.disabled=false;}});create.append(form);}
})().catch(e=>window.ArchPanel?.feedback(e.message,true));
