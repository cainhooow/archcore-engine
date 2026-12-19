(()=>{'use strict';const A=window.ArchPanel,root=document.querySelector('[data-ap-products]');if(!A||!root)return;const {el,api,route,money,badge,pager,skeleton,confirmation,feedback,cfg}=A,filters=document.querySelector('[data-ap-product-filters]'),bulk=document.querySelector('[data-ap-product-bulk]');let page=1,controller,selected=new Set();const isInventory=root.dataset.mode==='inventory';
const stockLabels={instock:'Em estoque',outofstock:'Sem estoque',onbackorder:'Sob encomenda'};
function stockControls(product){
 const status=el('select',{disabled:!cfg.canBulkProducts,'aria-label':'Status de estoque de '+product.name});
 for(const [value,label] of Object.entries(stockLabels))status.append(el('option',{value,disabled:cfg.noRestock&&value==='onbackorder'},cfg.noRestock&&value==='onbackorder'?'Sob encomenda (desativado na loja)':label));
 const quantity=product.manage_stock?el('input',{
  type:'number',min:-10000000,max:10000000,step:1,inputmode:'numeric',
  class:'ap-stock-quantity',disabled:!cfg.canBulkProducts,'aria-label':'Quantidade em estoque de '+product.name
 }):null;
 const controls=[quantity,status].filter(Boolean);
 function render(){
  if(quantity)quantity.value=product.stock_quantity??'';
  status.value=product.stock_status;
 }
 async function save(field,value){
  if(product[field]===value)return;
  for(const control of controls)control.disabled=true;
  try{
   const {data}=await api('products/'+product.id,{method:'POST',body:{
    product:{[field]:value},revision:product.revision,confirm:true
   }});
   Object.assign(product,data);await load();
   feedback('Estoque atualizado.');
  }catch(error){
   feedback(error.message,true);
  }finally{
   render();
   for(const control of controls)control.disabled=!cfg.canBulkProducts;
  }
 }
 quantity?.addEventListener('change',()=>{
  if(quantity.value===''||!quantity.validity.valid){
   render();
   feedback('Informe uma quantidade inteira válida.',true);
   return;
  }
  save('stock_quantity',quantity.valueAsNumber);
 });
 status.addEventListener('change',()=>save('stock_status',status.value));
 render();
 return {quantity:quantity||'—',status};
}
function bulkBar(){bulk.hidden=!selected.size;bulk.replaceChildren(el('span',{},`${selected.size} produto(s) selecionado(s)`));if(isInventory){for(const [status,label]of Object.entries(stockLabels).filter(([value])=>!cfg.noRestock||value!=='onbackorder')){const button=el('button',{type:'button',class:'ap-button ap-secondary'},label);button.addEventListener('click',async()=>{if(!await confirmation(label+'?',`Alterar status de estoque para ${label} nos ${selected.size} produtos?`))return;button.disabled=true;try{const {data}=await api('products/bulk',{method:'POST',body:{ids:[...selected],stock_status:status,confirm:true}});const errors=data.items.filter(x=>x.error);selected.clear();bulkBar();await load();feedback(errors.length?`${errors.length} produto(s) não puderam ser atualizados.`:'Status de estoque atualizado.',!!errors.length);}catch(e){feedback(e.message,true);button.disabled=false;}});bulk.append(button);}}else{for(const [status,label]of [['draft','Mover para rascunho'],...(cfg.canPublish?[['publish','Publicar']]:[])]){const button=el('button',{type:'button',class:'ap-button ap-secondary'},label);button.addEventListener('click',async()=>{if(!await confirmation(label+'?',`Aplicar a ação aos ${selected.size} produtos selecionados? A visibilidade na loja será alterada.`))return;button.disabled=true;try{const {data}=await api('products/bulk',{method:'POST',body:{ids:[...selected],status,confirm:true}});const errors=data.items.filter(x=>x.error);selected.clear();bulkBar();await load();feedback(errors.length?`${errors.length} produto(s) não puderam ser atualizados. Confira os cadastros.`:'Ação aplicada pelo WooCommerce.',!!errors.length);}catch(e){feedback(e.message,true);button.disabled=false;}});bulk.append(button);}}}
// Keep the applied filters when switching to WooCommerce's advanced actions.
function completeList(query){
 const link=document.querySelector('[data-ap-product-complete]');if(!link)return;
 const url=new URL(link.href);
 for(const [source,target] of [['search','s'],['status','post_status'],['type','product_type'],['stock_status','stock_status']]){
  const value=query.get(source);if(value&&value!=='any')url.searchParams.set(target,value);else url.searchParams.delete(target);
 }
 // Native lists have their own page size; start at the first matching page.
 url.searchParams.delete('paged');link.href=url.href;link.textContent=query.get('availability')?'Abrir no WooCommerce (filtros básicos)':'Abrir no WooCommerce';link.title=query.get('availability')?'Disponibilidade parcial é calculada no ArchPanel; a lista nativa conserva busca, status, tipo e estoque.':'';
}
function read(){const q=new URL(location.href).searchParams;for(const key of ['search','status','stock_status','type','availability'])filters.elements[key].value=q.get(key)??filters.elements[key].querySelector('option')?.value??'';page=Math.max(1,Number(q.get('p'))||1);}
async function load(push=false){controller?.abort();controller=new AbortController();const {signal}=controller;skeleton(root,isInventory?'Carregando estoque…':'Carregando catálogo…','table');const query=new URLSearchParams(new FormData(filters));query.set('page',page);completeList(query);if(push){const url=new URL(location.href);for(const[k,v]of query)url.searchParams.set(k==='page'?'p':k,v);history.pushState({apProducts:true},'',url);}try{const {data}=await api('products?'+query,{signal});if(signal.aborted)return;selected.clear();bulkBar();const card=el('section',{class:'ap-card ap-list-card'});if(!data.items.length)card.append(el('p',{class:'ap-empty'},isInventory?'Nenhum produto no estoque. Ajuste os filtros.':'Nenhum produto encontrado. Ajuste os filtros ou crie um novo produto.'));else{const table=el('table',{class:'ap-data-table ap-responsive-table ap-product-table'}),thead=el('thead'),header=el('tr');const cols=isInventory?['Selecionar','Produto','SKU','Estoque','Qtd.','Status estoque','Preço']:['Selecionar','Produto','Tipo / SKU','Preço','Estoque','Status'];cols.forEach(text=>header.append(el('th',{scope:'col'},text)));thead.append(header);table.append(thead);const tbody=el('tbody');for(const product of data.items){const row=el('tr'),check=el('input',{type:'checkbox',disabled:!cfg.canBulkProducts,'aria-label':cfg.canBulkProducts?'Selecionar '+product.name:'Ações em lote indisponíveis para sua conta'});check.addEventListener('change',()=>{if(check.checked)selected.add(product.id);else selected.delete(product.id);bulkBar();});const name=el('a',{href:route('product',{id:product.id}),class:'ap-product-name'});if(product.images?.[0]){const image=el('img',{src:product.images[0].src,alt:'',width:44,height:44,loading:'lazy'});name.append(image);}name.append(el('span',{},product.name));const productName=el('div',{},name);const availability=product.availability;if(availability){const info=el('div',{},el('strong',{},availability.label));if(!availability.storefront_available&&!availability.discontinued)info.append(el('small',{},' Não vendável na vitrine; conferir preço/cadastro.'));if(availability.discontinued)info.append(el('small',{},' Descontinuado na fila ativa; histórico preservado.'));if(product.type==='variable'){const detail=el('details',{},el('summary',{},`${availability.available} variação(ões) disponível(is) · ${availability.unavailable} indisponível(is)`));for(const v of availability.variations||[])detail.append(el('p',{},`#${v.id} ${v.name||v.sku} · ${v.available?'Disponível':(cfg.noRestock?'Indisponível · sem reposição':'Indisponível')}`));info.append(detail);}productName.append(info);}if(isInventory){const sku=el('span',{},product.sku||'—');const {quantity:qty,status:stockStatusSelect}=stockControls(product);row.append(el('td',{'data-label':'Selecionar'},el('label',{class:'ap-selection-control'},check,el('span',{class:'screen-reader-text'},'Selecionar '+product.name))),el('td',{'data-label':'Produto'},productName),el('td',{'data-label':'SKU'},sku),el('td',{'data-label':'Estoque'},product.manage_stock?'Controlado':'Não controlado'),el('td',{'data-label':'Qtd.'},qty),el('td',{'data-label':'Status estoque'},stockStatusSelect),el('td',{'data-label':'Preço'},money(product.price??0,product.currency)));}else{const stock=product.type==='variable'?'Ver variações':product.manage_stock?`${product.stock_quantity??0} un.`:(stockLabels[product.stock_status]||product.stock_status);row.append(el('td',{'data-label':'Selecionar'},el('label',{class:'ap-selection-control'},check,el('span',{class:'screen-reader-text'},'Selecionar '+product.name))),el('td',{'data-label':'Produto'},productName),el('td',{'data-label':'Tipo / SKU'},el('span',{},({simple:'Simples',variable:'Com variações',external:'Externo',grouped:'Agrupado'}[product.type]||product.type)),el('small',{class:'ap-muted'},product.sku||'Sem SKU')),el('td',{'data-label':'Preço'},product.price===''?'Sem preço':money(product.price)),el('td',{'data-label':'Estoque'},el('a',{href:route('product',{id:product.id,section:product.type==='variable'?'variations':'stock'})},stock)),el('td',{'data-label':'Status'},badge({publish:'Publicado',draft:'Rascunho',private:'Privado',pending:'Em revisão'}[product.status]||product.status,product.status)));}tbody.append(row);}table.append(tbody);card.append(table);}root.replaceChildren(card,pager(data.page,data.pages,data.total,n=>{page=n;load(true);A.scrollTop();}));root.dataset.loaded='true';feedback(isInventory?'Estoque atualizado.':'Catálogo atualizado.');}catch(e){if(e.name!=='AbortError'){if(root.dataset.loaded!=='true')root.replaceChildren(el('section',{class:'ap-card'},isInventory?'O estoque está indisponível. Use Filtrar para tentar novamente.':'Não foi possível carregar o catálogo. Use Filtrar para tentar novamente.'));feedback(e.message,true);}}finally{if(!signal.aborted){root.setAttribute('aria-busy','false');root.classList.remove('ap-refreshing');}}}
filters.addEventListener('submit',e=>{e.preventDefault();page=1;load(true);});window.addEventListener('popstate',()=>{read();load();});read();load();})();