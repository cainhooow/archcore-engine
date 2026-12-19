/* Organize existing native settings sections and keep their form and handlers. */
(() => {
 'use strict';
 const cfg=window.ArchPanelWorkspace;
 const shared=window.ArchPanelWorkspaceControls;
 if(cfg?.kind!=='fields'||!shared)return;
 const {q,all,node,button,heading}=shared;

 function settings(){
  const wrap=q('#wpbody-content > .wrap');
  const form=wrap&&q('form:has(.form-table)',wrap);
  if(!form)return;
  const profile=form.id==='your-profile'||form.id==='createuser';
  const wc=form.id==='mainform'&&wrap.classList.contains('woocommerce');
  const title=wc?'Configurações do WooCommerce':q(':scope > h1',wrap)?.textContent.trim()||'Configurações';
  const header=heading(title,null,{url:profile?cfg.profileBack.url:cfg.settings,label:profile?cfg.profileBack.label:'← Configurações'});
  if(!header)return;
  const addUser=profile&&q(':scope > .page-title-action',wrap);
  if(addUser){
   addUser.classList.add('ap-button','ap-secondary');
   header.actions.append(addUser);
  }
  const nativeTabs=wc&&q('.woo-nav-tab-wrapper,.woocommerce-settings-header-tabs,.nav-tab-wrapper',wrap);
  const links=nativeTabs?all('a[href]',nativeTabs):[];
  if(links.length>1){
   const categories=node('select',{'aria-label':'Área do WooCommerce'});
   for(const link of links){
    const option=node('option',{value:link.href,text:link.textContent.trim()});
    option.selected=link.matches('.nav-tab-active,.is-active,[aria-current="page"]');
    categories.append(option);
   }
   categories.addEventListener('change',()=>location.assign(categories.value));
   nativeTabs.classList.add('ap-wc-settings-native-categories');
   nativeTabs.after(node('label',{class:'ap-wc-settings-category'},node('span',{text:'Área do WooCommerce'}),categories));
  }

  const groups=[];
  for(const start of all(':scope > h2,:scope > h3',form)){
   const members=[start];
   for(let next=start.nextElementSibling;next&&!next.matches('h2,h3,.submit,input[type=hidden],.application-passwords,.woocommerce-save-button');next=next.nextElementSibling){
    if(next.matches('.update-nag,.notice'))break;
    members.push(next);
   }
   if(members.some(item=>item.matches('table.form-table')))groups.push({label:start.textContent.trim(),members});
  }
  const appPasswords=q(':scope > .application-passwords',form);
  if(profile&&appPasswords){
   const label=q('h2,h3',appPasswords)?.textContent.trim();
   if(label)groups.push({label,members:[appPasswords]});
  }

  const navigation=node('nav',{class:'ap-workspace-nav ap-settings-nav','aria-label':'Seções do formulário'});
  const picker=node('select',{class:'ap-settings-select','aria-label':'Seções do formulário'});
  const rows=all('.form-table > tbody > tr',form).filter(row=>q('input,textarea,select',row));
  const input=node('input',{type:'search',placeholder:profile?'Nome, e-mail, idioma…':'Nome da configuração'});
  const result=node('span',{class:'ap-workspace-result',role:'status'});
  const toolbar=node('div',{class:'ap-workspace-search'},node('label',{},node('span',{text:'Buscar no formulário'}),input),result);
  const firstFields=q(':scope > h2,:scope > h3,:scope > .form-table',form);
  if(firstFields)firstFields.before(toolbar);
  else header.head.after(toolbar);
  const sectionNav=groups.length>1;
  let selected=profile?Math.max(0,groups.findIndex(group=>group.members.some(item=>q('#first_name',item)))):0;
  if(sectionNav){
   for(const [index,group] of groups.entries()){
    group.button=button(group.label,()=>{selected=index;input.value='';render();});
    navigation.append(group.button);
    picker.append(node('option',{value:String(index),text:group.label}));
   }
   toolbar.after(navigation,picker);
   picker.addEventListener('change',()=>{selected=Number(picker.value);input.value='';render();});
  }

  function render(){
   const search=input.value.trim().toLocaleLowerCase('pt-BR');
   let matches=0;
   for(const row of rows){
    const visible=!search||row.textContent.toLocaleLowerCase('pt-BR').includes(search);
    row.classList.toggle('ap-field-search-hidden',!visible);
    if(visible)matches++;
   }
   if(sectionNav){
    picker.value=String(selected);
    for(const [index,group] of groups.entries()){
     const visible=search?group.members.some(item=>rows.some(row=>item.contains(row)&&!row.classList.contains('ap-field-search-hidden'))):index===selected;
     for(const item of group.members)item.classList.toggle('ap-settings-section-hidden',!visible);
     group.button.setAttribute('aria-pressed',String(!search&&index===selected));
    }
   }
   result.textContent=search?`${matches} ${matches===1?'campo encontrado':'campos encontrados'}`:'';
  }
  input.addEventListener('input',render);
  form.addEventListener('invalid',event=>{
   const index=groups.findIndex(group=>group.members.some(item=>item.contains(event.target)));
   if(index>=0)selected=index;
   input.value='';
   render();
  },true);
  render();
  document.body.classList.add('ap-workspace-ready');
 }

 window.jQuery(settings);
})();
