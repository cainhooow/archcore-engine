(()=>{'use strict';const cfg=window.ArchPanelEditor;if(!cfg)return;
document.body.classList.add('ap-editor');
const preference=cfg.theme,theme=preference==='system'?(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):preference;document.documentElement.dataset.apTheme=theme;if(new URL(location.href).searchParams.get('page')==='elementor-app')document.body.classList.toggle('eps-theme-dark',theme==='dark');
const w=window.wp,Menu=w?.editor?.PluginMoreMenuItem||w?.editPost?.PluginMoreMenuItem;
if(w?.plugins&&w?.element&&Menu)w.plugins.registerPlugin('archpanel-return',{render:()=>w.element.createElement(Menu,{href:cfg.url},cfg.label)});
// Elementor exposes its panel menu; do not modify its preview canvas or document.
if(window.jQuery)jQuery(window).on('elementor:init',()=>{const menu=window.elementor?.modules?.layouts?.panel?.pages?.menu?.Menu;if(menu?.addItem)menu.addItem({name:'archpanel',title:'Voltar ao ArchPanel',icon:'eicon-dashboard',type:'link',link:cfg.url},'navigate_from_page');});
if(new URL(location.href).searchParams.get('action')==='elementor'&&window.jQuery){
 const narrow=matchMedia('(max-width: 782px)');
 const addMobileControls=()=>{
  const editor=window.elementor;
  const mode=editor?.channels?.dataEditMode;
  const commands=window.$e;
  if(!narrow.matches||!mode||!commands?.run||document.getElementById('ap-elementor-panel-toggle'))return;
  const control=document.createElement('button');
  control.type='button';
  control.id='ap-elementor-panel-toggle';
  control.setAttribute('aria-controls','elementor-panel');
  const showPreview=()=>{
   editor.changeDeviceMode?.('mobile');
   commands.run('panel/close');
  };
  const sync=()=>{
   const preview=mode.request('activeMode')==='preview';
   control.textContent=preview?'Mostrar painel':'Ver prévia';
   control.setAttribute('aria-expanded',String(!preview));
  };
  control.addEventListener('click',()=>{
   if(mode.request('activeMode')==='preview')commands.run('panel/open');
   else showPreview();
  });
  document.body.classList.add('ap-elementor-mobile');
  document.body.append(control);
  mode.on('switch',sync);
  showPreview();
  sync();
 };
 const scheduleMobileControls=()=>{
  const editor=window.elementor;
  if(editor?.loaded)requestAnimationFrame(addMobileControls);
  else editor?.once?.('preview:loaded',()=>requestAnimationFrame(addMobileControls));
 };
 scheduleMobileControls();
 window.jQuery(window).one('elementor:init elementor:loaded',scheduleMobileControls);
 window.addEventListener('elementor/loaded',scheduleMobileControls,{once:true});
}
})();
