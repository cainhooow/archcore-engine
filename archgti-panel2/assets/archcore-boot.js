/* Tela de abertura do Studio (arquivo próprio: a CSP não permite script embutido). */
(function(){try{var m=localStorage.getItem('archpanel-theme');document.documentElement.dataset.theme=m==='dark'||m==='light'?m:matchMedia('(prefers-color-scheme:dark)').matches?'dark':'light'}catch(e){}var el=document.getElementById('acs-splash'),msg=document.getElementById('acs-stage'),act=document.getElementById('acs-actions'),t;
document.getElementById('acs-retry').addEventListener('click',function(){location.reload()});
function help(text){msg.textContent=text;act.hidden=false;act.querySelector('a').href=location.href}
t=setTimeout(function(){help('Está demorando mais que o normal. Você pode aguardar ou tentar de novo.')},15000);
window.__acBoot={stage:function(x){msg.textContent=x},done:function(){clearTimeout(t);el.classList.add('out');setTimeout(function(){el.remove()},260)},fail:function(x){clearTimeout(t);help(x);el.querySelector('.load').hidden=true}};
addEventListener('error',function(e){if(e.target&&e.target.tagName==='SCRIPT')window.__acBoot.fail('Não foi possível carregar o editor. Verifique a conexão.')},true)})();
