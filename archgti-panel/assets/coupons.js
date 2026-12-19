(async()=>{'use strict';const couponState=c=>{const today=new Date().toLocaleDateString('sv-SE');if(c.date_expires&&c.date_expires.slice(0,10)<today)return['failed','Expirado'];if(c.usage_limit&&c.usage_count>=c.usage_limit)return['failed','Limite atingido'];if(c.status&&c.status!=='publish')return['pending','Não publicado'];return['completed','Válido'];};const A=window.ArchPanel;if(!A)return;const{el,field,select,api,route,badge,pager,skeleton,confirmation,feedback,watch,markDirty,cfg}=A;const types=[{value:'percent',label:'Percentual'},{value:'fixed_cart',label:'Valor no carrinho'},{value:'fixed_product',label:'Valor por produto'}],list=document.querySelector('[data-ap-coupons]');if(list){const form=document.querySelector('[data-ap-coupon-search]');let page=1;function readURL(){const q=new URL(location.href).searchParams;form.elements.search.value=q.get('search')||'';page=Math.max(1,Number(q.get('p'))||1);}async function load(push=false){if(push){const u=new URL(location.href);u.searchParams.set('search',form.elements.search.value);u.searchParams.set('p',page);history.pushState({apCoupons:true},'',u);}skeleton(list,'Carregando cupons…','table');try{const{data}=await api('coupons?page='+page+'&search='+encodeURIComponent(form.elements.search.value)),card=el('section',{class:'ap-card ap-list-card'});if(!data.items.length)card.append(el('p',{class:'ap-empty'},'Nenhum cupom encontrado.'));else{const table=el('table',{class:'ap-data-table ap-responsive-table'}),thead=el('thead'),tr=el('tr');['Código','Tipo','Valor','Utilizações','Situação','Expiração'].forEach(text=>tr.append(el('th',{scope:'col'},text)));thead.append(tr);table.append(thead);const tbody=el('tbody');for(const coupon of data.items){const row=el('tr');row.append(el('td',{'data-label':'Código'},el('a',{href:route('coupon',{id:coupon.id})},coupon.code)),el('td',{'data-label':'Tipo'},types.find(x=>x.value===coupon.discount_type)?.label||coupon.discount_type),el('td',{'data-label':'Valor'},coupon.discount_type==='percent'?coupon.amount+'%':A.money(coupon.amount)),el('td',{'data-label':'Utilizações'},String(coupon.usage_count)+(coupon.usage_limit?' / '+coupon.usage_limit:'')),el('td',{'data-label':'Situação'},el('span',{class:'ap-badge','data-status':couponState(coupon)[0]},couponState(coupon)[1])),el('td',{'data-label':'Expiração'},coupon.date_expires?coupon.date_expires.slice(0,10).split('-').reverse().join('/'):'Sem data'));tbody.append(row);}table.append(tbody);card.append(table);}list.replaceChildren(card,pager(data.page,data.pages,data.total,n=>{page=n;load(true);A.scrollTop();}));list.dataset.loaded='true';feedback('Cupons atualizados.');}catch(e){feedback(e.message,true);if(list.dataset.loaded!=='true')list.replaceChildren(el('section',{class:'ap-card'},'Os cupons estão indisponíveis. Use Buscar para tentar novamente.'));}finally{list.setAttribute('aria-busy','false');list.classList.remove('ap-refreshing');}}form.addEventListener('submit',e=>{e.preventDefault();page=1;load(true);});window.addEventListener('popstate',()=>{readURL();load();});readURL();await load();}
const root=document.querySelector('[data-ap-coupon-editor]');
if(!root)return;
const id=Number(new URL(location.href).searchParams.get('id'));
const coupon=id?(await api('coupons/'+id)).data:null;
const form=el('form',{class:'ap-form-card ap-stack'});
const changed=new Set(),token=crypto.randomUUID();
const code=field('Código do cupom','code','text',coupon?.code||'',{required:true,maxlength:64});
const type=select('Tipo de desconto','discount_type',types,coupon?.discount_type||'percent');
const amount=field('Valor do desconto','amount','number',coupon?.amount||'',{required:true,min:0,step:'0.01',inputmode:'decimal'});
const description=el('label',{class:'ap-field ap-field-wide'},el('span',{},'Descrição interna'),
 el('textarea',{name:'description',rows:3},coupon?.description||''));
const expiry=field('Válido até (fim do dia na loja)','date_expires','date',coupon?.date_expires?.slice(0,10)||'');
const limit=field('Limite de utilizações','usage_limit','number',coupon?.usage_limit??'',{min:1,step:1,inputmode:'numeric'});
const perUser=field('Limite por cliente','usage_limit_per_user','number',coupon?.usage_limit_per_user??'',{min:1,step:1,inputmode:'numeric'});
const min=field('Compra mínima','minimum_amount','number',coupon?.minimum_amount||'',{min:0,step:'0.01',inputmode:'decimal'});
const max=field('Compra máxima','maximum_amount','number',coupon?.maximum_amount||'',{min:0,step:'0.01',inputmode:'decimal'});
const checkbox=(name,label)=>el('label',{class:'ap-checkbox ap-field-wide'},el('input',{type:'checkbox',name,checked:coupon?.[name]}),label);
const save=el('button',{type:'submit',class:'ap-button'},id?'Salvar cupom':'Criar cupom');
code.classList.add('ap-field-wide');
form.append(
 el('section',{class:'ap-card'},el('h2',{},'Desconto'),el('div',{class:'ap-form-grid'},code,type,amount,description)),
 A.disclosure('Validade e limites de uso',expiry,limit,perUser),
 A.disclosure('Regras de compra',min,max,checkbox('individual_use','Usar somente este cupom no pedido'),
  checkbox('exclude_sale_items','Excluir produtos em promoção'),checkbox('free_shipping','Permitir frete grátis')),
 A.stickyActions(save)
);
const updateMax=()=>{
 const input=amount.querySelector('input');
 if(form.elements.discount_type.value==='percent')input.max=100;
 else input.removeAttribute('max');
};
form.elements.discount_type.addEventListener('change',updateMax);
updateMax();
for(const event of ['input','change'])form.addEventListener(event,e=>changed.add(e.target.name));
watch(form);
form.addEventListener('submit',async event=>{
 event.preventDefault();
 if(!await confirmation(id?'Salvar cupom?':'Criar cupom?',`Confirma as regras do cupom “${form.elements.code.value}”?`))return;
 save.disabled=true;
 const data={};
 for(const control of form.elements){
  if(!control.name||(coupon&&!changed.has(control.name)))continue;
  const {name,value}=control;
  if(control.type==='checkbox')data[name]=control.checked;
  else if(name==='usage_limit'||name==='usage_limit_per_user')data[name]=value===''?null:Number(value);
  else if(name==='date_expires')data[name]=value===''?null:value+'T23:59:59';
  else data[name]=value;
 }
 try{
  const result=(await api('coupons'+(id?'/'+id:''),{method:'POST',body:{coupon:data,...(coupon?{revision:coupon.revision}:{}),confirm:true},token})).data;
  markDirty(false);
  root.replaceChildren(el('section',{class:'ap-card'},badge('Salvo','completed'),el('h2',{},'Cupom salvo'),
   el('p',{},result.code),el('a',{href:route('coupons'),class:'ap-button'},'Voltar aos cupons'),
   el('p',{},el('a',{href:result.native_url},'Editar restrições e integrações'))));
  feedback('Cupom confirmado pelo WooCommerce.');
 }catch(error){
  feedback(error.message,true);
  save.disabled=false;
 }
});
root.replaceChildren(form);
root.setAttribute('aria-busy','false');
if(coupon)root.append(el('p',{class:'ap-muted'},'Restrições por produto, categoria, e-mail e integrações: ',el('a',{href:coupon.native_url},'Editar restrições e integrações')));
})().catch(error=>{
 const A=window.ArchPanel;
 A?.feedback(error.message,true);
 const root=document.querySelector('[data-ap-coupon-editor]');
 if(root){
  root.replaceChildren(A.el('section',{class:'ap-card'},A.el('p',{role:'alert'},error.message),
   A.el('a',{href:A.route('coupons')},'Voltar aos cupons')));
  root.setAttribute('aria-busy','false');
 }
});
