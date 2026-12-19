/* ArchPanel product workspace. Native WooCommerce/WordPress fields, hooks and save remain authoritative. */
(() => {
'use strict';
const cfg=window.ArchPanelWorkspace;
if(!cfg||cfg.kind!=='product'||!window.jQuery)return;
const $=window.jQuery;
const q=(selector,root=document)=>root.querySelector(selector);
const all=(selector,root=document)=>[...root.querySelectorAll(selector)];
function node(tag,props={},...children){
 const element=document.createElement(tag);
 for(const[key,value]of Object.entries(props)){
  if(key==='class')element.className=value;
  else if(key==='text')element.textContent=value;
  else if(['checked','disabled','hidden'].includes(key))element[key]=Boolean(value);
  else if(value!==null&&value!==undefined)element.setAttribute(key,value);
 }
 for(const child of children)if(child!==null&&child!==undefined)element.append(child);
 return element;
}
function notify(message,error=false){
 let region=q('.ap-workspace-feedback');
 if(!region){region=node('div',{class:'ap-workspace-feedback',role:'status','aria-live':'polite'});q('#wpbody-content')?.prepend(region);}
 region.classList.toggle('is-error',error);region.setAttribute('role',error?'alert':'status');region.textContent=message;
}
const SECTIONS=[
 ['information','Informações gerais'],
 ['description','Descrição'],
 ['pricing','Preços'],
 ['inventory','Estoque'],
 ['attributes','Atributos'],
 ['variations','Variações'],
 ['media','Mídia'],
 ['taxonomy','Categorias e tags'],
 ['shipping','Entrega'],
 ['related','Produtos relacionados'],
 ['publication','Publicação'],
 ['integrations','Integrações'],
 ['advanced','Configurações avançadas']
];
const STATUS={publish:'Publicado',draft:'Rascunho',pending:'Em revisão',private:'Privado',future:'Agendado','auto-draft':'Novo produto',trash:'Na lixeira'};
const TYPE={simple:'Produto simples',variable:'Produto variável',grouped:'Produto agrupado',external:'Produto externo'};
const LEGACY_SECTION={basic:'information',stock:'inventory',images:'media'};
function product(){
 const form=q('form#post'),nativeSave=q('#publish'),productData=q('#woocommerce-product-data');
 const nativePanels=productData?.querySelector('.panel-wrap.product_data');
 const postBody=form?.querySelector('#post-body');
 const longDescription=form?.querySelector('#post-body-content');
 const shortDescription=form?.querySelector('#postexcerpt');
 if(!form||!nativePanels||!postBody||!longDescription||!nativeSave||form.dataset.apWorkspace==='true')return;
 const wrap=q('#wpbody-content>.wrap')||q('#wpbody-content .wrap');if(!wrap)return;
 form.dataset.apWorkspace='true';
 postBody.classList.add('ap-product-grid');
 const title=q('#title'),type=q('#product-type'),postStatus=q('#post_status');
 if(title){title.setAttribute('aria-label','Nome do produto');title.placeholder='Nome do produto';}
 const state={active:'information',dirty:false,integration:'',sections:new Map(),buttons:new Map()};
 const initialSection=LEGACY_SECTION[cfg.section]||cfg.section;

 // Contextual header: one product title, one state and one authoritative save action.
 for(const element of all(':scope>h1,:scope>.page-title-action',wrap))element.hidden=true;
 const back=node('a',{class:'ap-workspace-back',href:cfg.products,text:'← Produtos'});
 const name=node('h1',{text:title?.value.trim()||(q('#original_post_status')?.value==='auto-draft'?'Novo produto':'Editar produto')});
 const status=node('span',{class:'ap-product-status',text:STATUS[postStatus?.value]||STATUS[q('#original_post_status')?.value]||'Rascunho'});
 const typeBadge=node('span',{class:'ap-product-type',text:TYPE[type?.value]||type?.selectedOptions[0]?.textContent||'Produto'});
 const titleLine=node('div',{class:'ap-product-heading-line'},name,status);
 const saveState=node('span',{class:'ap-workspace-save-state',role:'status','aria-live':'polite',hidden:true});
 const save=node('button',{class:'ap-button ap-product-save',type:'button',text:'Salvar produto'});
 const nativePreview=q('#post-preview',form);
 const preview=nativePreview&&node('button',{class:'ap-button ap-secondary ap-product-preview',type:'button',text:'Visualizar'});
 preview?.addEventListener('click',()=>nativePreview.click());
 if(nativePreview)nativePreview.hidden=true;
 const actions=node('div',{class:'ap-workspace-actions'},saveState,preview,save);
 const header=node('header',{class:'ap-workspace-heading ap-product-heading'},node('div',{class:'ap-workspace-heading-copy'},back,titleLine,node('p',{},typeBadge)),actions);
 wrap.prepend(header);

 const nav=node('nav',{class:'ap-product-nav','aria-label':'Seções do produto'});
 const navList=node('div',{class:'ap-product-nav-list'});
 const sectionSelect=node('select',{'aria-label':'Seções do produto',class:'ap-product-section-select'});
 const stage=node('div',{class:'ap-product-stage'});
 postBody.prepend(node('aside',{class:'ap-product-sidebar'},nav,sectionSelect));
 nav.append(navList);
 nativePanels.prepend(stage);
 for(const[id,label]of SECTIONS){
  const isDescription=id==='description';
  const controlled=isDescription?['post-body-content',shortDescription?.id].filter(Boolean).join(' '):'ap-product-section-'+id;
  const button=node('button',{class:'ap-product-nav-button',type:'button','data-section':id,'aria-controls':controlled,text:label});
  const body=node('div',{class:'ap-product-section-body'});
  const heading=node('header',{class:'ap-product-section-heading'},node('h2',{id:'ap-product-title-'+id,text:label}));
  const section=isDescription?longDescription:node('section',{id:controlled},heading,body);
  section.classList.add('ap-product-section');
  section.dataset.productSection=id;
  section.setAttribute('aria-labelledby','ap-product-title-'+id);
  section.hidden=true;
  if(isDescription){
   section.prepend(heading);
   shortDescription?.classList.add('ap-product-section','ap-product-short-description');
  }else stage.append(section);
  state.sections.set(id,{element:section,body,button,nativeTab:null});
  state.buttons.set(id,button);
  navList.append(button);
  sectionSelect.append(node('option',{value:id,text:label}));
  button.addEventListener('click',()=>activate(id));
 }
 sectionSelect.addEventListener('change',()=>activate(sectionSelect.value));
 navList.addEventListener('keydown',event=>{
  if(!['ArrowDown','ArrowUp','ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
  const buttons=[...state.buttons.values()].filter(button=>!button.disabled),current=buttons.indexOf(document.activeElement);if(current<0)return;
  event.preventDefault();let next=event.key==='Home'?0:event.key==='End'?buttons.length-1:(current+(['ArrowDown','ArrowRight'].includes(event.key)?1:-1)+buttons.length)%buttons.length;buttons[next].focus();buttons[next].click();
 });

 function add(sectionId,element,nativeTab=null){
  if(!element)return;
  const section=state.sections.get(sectionId);if(!section)return;
  section.body.append(element);element.classList.add('ap-native-content');
  if(nativeTab)section.nativeTab=nativeTab;
 }
 function nativeTabFor(panel){
  if(!panel?.id)return null;
  return all('.product_data_tabs a',productData).find(anchor=>anchor.getAttribute('href')==='#'+panel.id)||null;
 }

 // Product type stays native and visible in Information; its metabox chrome is not rendered.
 const typeOptions=q('.type_box',productData);
 if(type&&typeOptions){
  const label=type.closest('label');
  label?.prepend(node('span',{class:'ap-product-field-label',text:'Tipo de produto'}));
  if(typeOptions.firstChild?.nodeType===Node.TEXT_NODE)typeOptions.firstChild.remove();
  typeOptions.classList.remove('hidden');
  typeOptions.classList.add('ap-product-type-field');
  add('information',typeOptions);
 }
 const titleLabel=q('#title-prompt-text');
 if(titleLabel&&title)titleLabel.textContent='Nome do produto';
 add('information',q('#titlediv'));

 const panelSections={general_product_data:'pricing',inventory_product_data:'inventory',product_attributes:'attributes',variable_product_options:'variations',shipping_product_data:'shipping',linked_product_data:'related',advanced_product_data:'advanced'};
 const integrationPanels=[];
 // The extension's native click handlers remain authoritative; expose its span actions to keyboards.
 for(const control of all('.cfvsw-save-swatches,.cfvsw-reset-swatches',productData)){
  control.setAttribute('role','button');control.tabIndex=0;
  control.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();control.click();}});
 }
 for(const [index,control]of all('.cfvsw-attribute-type-select',productData).entries()){
  const label=control.parentElement.querySelector('label');
  if(label){if(!control.id)control.id='ap-swatches-type-'+index;label.htmlFor=control.id;}
 }

 for(const panel of all(':scope > .panel[id]',nativePanels)){
  const sectionId=panelSections[panel.id];
  if(sectionId)add(sectionId,panel,nativeTabFor(panel));
  else{integrationPanels.push(panel);add('integrations',panel,nativeTabFor(panel));}
 }

 add('media',q('#postimagediv'));add('media',q('#woocommerce-product-images'));
 const taxonomy=new Set(['product_catdiv','tagsdiv-product_tag']);
 for(const box of all('#poststuff .postbox')){
  if(box===productData||box===shortDescription||box.closest('.ap-product-section'))continue;
  if(box.id==='submitdiv')add('publication',box);
  else if(taxonomy.has(box.id)||box.matches('.categorydiv,.tagsdiv')||q('.categorydiv,.tagsdiv',box))add('taxonomy',box);
  else if(['slugdiv','authordiv','revisionsdiv','commentsdiv','commentstatusdiv'].includes(box.id))add('advanced',box);
  else add('integrations',box);
 }
 // Non-metabox integration output is preserved rather than discarded.
 for(const element of all('#normal-sortables > :not(.postbox),#advanced-sortables > :not(.postbox)')){
  if(element.id&&!element.matches('script, style, template, input[type=hidden]')&&!element.closest('.ap-product-section'))add('integrations',element);
 }

 // Taxonomy search filters the native hierarchical checkboxes without replacing their values.
 const taxonomyBody=state.sections.get('taxonomy').body;
 const taxonomySearch=node('input',{type:'search',placeholder:'Buscar categoria ou marca…','aria-label':'Buscar nas listas de categorias e marcas'});
 const taxonomyCount=node('span',{class:'ap-taxonomy-count',role:'status','aria-live':'polite'});
 const taxonomyTools=node('div',{class:'ap-taxonomy-tools'},node('label',{},node('span',{text:'Encontrar taxonomia'}),taxonomySearch),taxonomyCount);taxonomyBody.prepend(taxonomyTools);
 function filterTaxonomies(){
  const term=taxonomySearch.value.trim().toLocaleLowerCase('pt-BR');
  const selected=new Set();
  for(const box of all('.categorydiv',taxonomyBody)){
   const items=all('.categorychecklist li',box);
   for(const item of items.reverse()){
    const input=q(':scope > label input[type="checkbox"]',item);
    if(input?.checked)selected.add(input.name+'='+input.value);
    const label=q(':scope > label',item)?.textContent.toLocaleLowerCase('pt-BR')||'';
    item.hidden=Boolean(term&&!label.includes(term)&&!q(':scope > ul > li:not([hidden])',item));
   }
  }
  const checked=selected.size;
  taxonomyCount.textContent=checked===1?'1 termo selecionado':checked+' termos selecionados';
 }
 taxonomySearch.addEventListener('input',filterTaxonomies);taxonomyBody.addEventListener('change',event=>{if(event.target.matches('input[type="checkbox"]'))setTimeout(filterTaxonomies,0);});filterTaxonomies();

 // Unknown Woo panels receive a compact local selector; native tab handlers still do the work.
 if(integrationPanels.length){
  const integrations=state.sections.get('integrations');
  const picker=node('div',{class:'ap-integration-picker','aria-label':'Integrações com campos no cadastro'});
  const validPanels=integrationPanels.filter(panel=>panel.id&&nativeTabFor(panel));
  for(const panel of validPanels){
   const tab=nativeTabFor(panel),label=tab?.textContent.trim()||panel.id.replaceAll('_',' ');
   const button=node('button',{class:'ap-button ap-secondary',type:'button',text:label,'data-integration-panel':panel.id});
   button.addEventListener('click',()=>{
    state.integration=panel.id;
    integrations.nativeTab=tab;
    tab.click();
    syncIntegrationButtons();
   });picker.append(button);
  }
  if(validPanels.length){integrations.body.prepend(picker);state.integration=validPanels[0].id;integrations.nativeTab=nativeTabFor(validPanels[0]);}
 }
 function syncIntegrationButtons(){for(const button of all('[data-integration-panel]',state.sections.get('integrations').body)){const active=button.dataset.integrationPanel===state.integration;button.classList.toggle('is-active',active);button.setAttribute('aria-pressed',String(active));}}

 function currentSection(){return state.sections.get(state.active);}
 function syncHeader(){
  const value=postStatus?.value||q('#original_post_status')?.value||'draft';status.textContent=STATUS[value]||value;status.dataset.status=value;
  name.textContent=title?.value.trim()||(value==='auto-draft'?'Novo produto':'Produto sem nome');
  typeBadge.textContent=TYPE[type?.value]||type?.selectedOptions[0]?.textContent||'Produto';
  saveState.hidden=!state.dirty;
  saveState.textContent=state.dirty?'Alterações não salvas':'';
  saveState.classList.toggle('is-dirty',state.dirty);
  save.disabled=Boolean(nativeSave?.disabled);
 }
 function activate(id,options={}){
  if(!state.sections.has(id))id='information';
  // Sync an editor before hiding it; never recreate or clone its textarea/iframe.
  if(state.active==='description'&&id!=='description'){
   window.ArchPanelEditorSwitch?.sync('content');window.ArchPanelEditorSwitch?.sync('excerpt');
  }
  state.active=id;
  postBody.dataset.apProductSection=id;
  sectionSelect.value=id;
  if(shortDescription)shortDescription.hidden=id!=='description';
  for(const[key,section]of state.sections){const active=key===id;section.element.hidden=!active;section.button.classList.toggle('is-active',active);if(active)section.button.setAttribute('aria-current','page');else section.button.removeAttribute('aria-current');}
  const section=currentSection();
  if(section.nativeTab)section.nativeTab.click();
  if(options.updateUrl!==false){const url=new URL(location.href);url.searchParams.set('section',id);history.replaceState({...history.state,apProductSection:id},'',url);}
  if(options.focus)q('h2',section.element)?.focus();
  syncIntegrationButtons();
 }
 function markDirty(event){
  if(event?.target.closest('.ap-product-section-select,.ap-taxonomy-tools,.ap-pv,.ap-pv__select'))return;
  if(!state.dirty){state.dirty=true;syncHeader();}
 }
 title?.addEventListener('input',()=>{name.textContent=title.value.trim()||'Produto sem nome';markDirty();});
 type?.addEventListener('change',syncHeader);
 postStatus?.addEventListener('change',syncHeader);
 form.addEventListener('input',markDirty);
 form.addEventListener('change',markDirty);
 form.addEventListener('ap-product-editor-change',markDirty);
 $(document).on('heartbeat-tick.apProductWorkspace',syncHeader);

 if(nativeSave){
  nativeSave.classList.add('ap-workspace-original-save');nativeSave.tabIndex=-1;nativeSave.setAttribute('aria-hidden','true');
  save.addEventListener('click',()=>{
   if(nativeSave.disabled)return;
   window.ArchPanelEditorSwitch?.sync('content');window.ArchPanelEditorSwitch?.sync('excerpt');
   save.disabled=true;save.textContent='Salvando…';saveState.textContent='Enviando ao WordPress…';nativeSave.click();
   setTimeout(()=>{save.textContent='Salvar produto';syncHeader();},1500);
  });
  form.addEventListener('submit',event=>{queueMicrotask(()=>{if(event.defaultPrevented){save.disabled=false;save.textContent='Salvar produto';syncHeader();}else{save.disabled=true;save.textContent='Salvando…';}});});
 }
 form.addEventListener('invalid',event=>{
  const section=event.target.closest('.ap-product-section');
  if(section){activate(section.dataset.productSection,{updateUrl:false});requestAnimationFrame(()=>event.target.focus({preventScroll:false}));}
 },true);

 // Keep help affordances on the same baseline as their labels without changing handlers.
 for(const field of all('.ap-product-section .form-field')){
  const label=q(':scope>label',field);if(!label)continue;
  for(const tip of all(':scope>.woocommerce-help-tip,:scope>.help-tip',field))label.append(tip);
 }
 // Native metabox headers become compact subsection headers; ordering controls are irrelevant here.
 for(const box of all('.ap-product-section .postbox')){
  box.classList.add('ap-native-block');box.classList.remove('closed');
  const heading=q(':scope>.postbox-header h2',box);if(heading)heading.classList.add('ap-native-block-title');
 }
 const section=state.sections.has(initialSection)?initialSection:'information';
 window.ArchPanelProductVariations?.mount(form);
 window.ArchPanelProductWorkspace={activate,state,syncHeader};
 const active=q('.ap-nav-link[href*="route=products"]');if(active){active.classList.add('is-active');active.setAttribute('aria-current','page');}
 document.body.classList.add('ap-workspace-ready');
 activate(section,{updateUrl:false});
 syncHeader();
}

// Store policy keeps native quantities editable, but new backorders are not offered.
function noRestockControls(){
 if(!cfg.noRestock)return;
 const fields=new Map();
 document.querySelectorAll('[name="_backorders"],[name^="variable_backorders["]').forEach(control=>{
  if(control.type==='hidden')return;
  if(!fields.has(control.name))fields.set(control.name,[]);fields.get(control.name).push(control);
  if(control.tagName==='SELECT'){for(const option of control.options)if(option.value!=='no')option.disabled=true;}
  else if(control.type==='radio'&&control.value!=='no')control.disabled=true;
  control.title='Esta loja não trabalha com reposição ou encomendas. Valores históricos são preservados.';
 });
 document.querySelectorAll('[name="_stock_status"],[name^="variable_stock_status["]').forEach(control=>{
  if(control.type==='hidden')return;
  if(!fields.has(control.name))fields.set(control.name,[]);fields.get(control.name).push(control);
  if(control.tagName==='SELECT'){const option=control.querySelector('option[value="onbackorder"]');if(option)option.disabled=true;}
  else if(control.type==='radio'&&control.value==='onbackorder')control.disabled=true;
 });
 // Preserve legacy native values on unrelated saves; explicit allowed changes still take effect.
 for(const [name,controls] of fields){
  const selected=controls.find(c=>c.tagName==='SELECT'||c.checked);if(!selected)continue;
  const legacy=name.includes('backorders')?selected.value!=='no':selected.value==='onbackorder';
  let hidden=[...document.querySelectorAll('[data-ap-legacy-stock-value]')].find(e=>e.name===name);
  if(legacy||hidden){if(!hidden){hidden=document.createElement('input');hidden.type='hidden';hidden.name=name;hidden.dataset.apLegacyStockValue='';selected.after(hidden);}hidden.value=selected.value;}
 }
}
$(noRestockControls);
$(document).on('woocommerce_variations_loaded woocommerce_variations_added',noRestockControls);
$(document).on('change','[name="_manage_stock"],[name^="variable_manage_stock["],[name="_backorders"],[name^="variable_backorders["],[name="_stock_status"],[name^="variable_stock_status["]',()=>queueMicrotask(noRestockControls));
// WooCommerce binds its tabs and moves the native type controls during its ready handler.
$(function () {
 try{product();}catch(error){console.error('ArchPanel product workspace:',error);notify('O editor de produto não pôde ser iniciado. Recarregue a página.',true);}
});
})();
