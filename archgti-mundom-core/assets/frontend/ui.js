/* ArchGTi MundoM Core public UI API 1.0.0. Delegated events; no DOM observer. */
(() => {
    'use strict';
    const emit = (name, detail, root=document) => root.dispatchEvent(new CustomEvent(`archgti:${name}`, {bubbles:true, detail}));
    const mounted = new WeakMap();
    const definitions = new Map();
    let preference=null;
    const systemTheme=matchMedia('(prefers-color-scheme:dark)');
    const modal = {
        open(id) { const el = document.getElementById(id); if (!(el instanceof HTMLDialogElement) || el.open) return false; el.showModal(); emit('modal:open', {id, element:el}); return true; },
        close(id) { const el = document.getElementById(id); if (!(el instanceof HTMLDialogElement) || !el.open) return false; el.close(); return true; }
    };
    const components = {
        register(id, setup) { if (!/^[a-z][a-z0-9_.-]{0,80}$/.test(id) || typeof setup !== 'function' || definitions.has(id)) return false; definitions.set(id, setup); return true; },
        mount(root=document) { const nodes = [...(root.matches?.('[data-ag-component]') ? [root] : []), ...root.querySelectorAll('[data-ag-component]')]; for (const node of nodes) { const id=node.dataset.agComponent, setup=definitions.get(id); if (!setup) continue; let ids=mounted.get(node); if (!ids) { ids=new Set(); mounted.set(node,ids); } if (!ids.has(id)) { ids.add(id); setup(node); } } }
    };
    const theme = {
        set(choice) { if (!['dark','light','system'].includes(choice)) return false; const cfg=document.getElementById('ag-theme-config'); if (!cfg && !document.body.classList.contains('ag-showcase')) return false; preference=choice;let settings={remember:false}; try { if(cfg)settings=JSON.parse(cfg.textContent); if(settings.remember)localStorage.setItem('ag-mundom-theme', choice); } catch (_) {} const value=choice==='system'?(systemTheme.matches?'dark':'light'):choice; document.documentElement.dataset.agTheme=value; emit('theme:changed',{theme:value,preference:choice}); return true; },
        get() { return document.documentElement.dataset.agTheme || 'dark'; }
    };
    systemTheme.addEventListener('change',()=>{if(preference==='system')theme.set('system');});
    const themeConfig=document.getElementById('ag-theme-config');
    if(themeConfig){try{const cfg=JSON.parse(themeConfig.textContent);let chosen=cfg.default;if(cfg.remember){try{chosen=localStorage.getItem('ag-mundom-theme')||chosen;}catch(_){}}theme.set(chosen);}catch(_){}}
    document.addEventListener('close', event => { if(event.target instanceof HTMLDialogElement)emit('modal:close',{id:event.target.id,element:event.target}); },true);
    document.addEventListener('click', event => {
        const open=event.target.closest('[data-ag-open]'); if(open){event.preventDefault();modal.open(open.dataset.agOpen);return;}
        const close=event.target.closest('[data-ag-close]'); if(close){event.preventDefault();const dialog=close.closest('dialog');if(dialog)modal.close(dialog.id);return;}
        const step=event.target.closest('.ag-quantity [data-ag-step]'); if(step){event.preventDefault();const input=step.closest('.ag-quantity').querySelector('input');try{+step.dataset.agStep>0?input.stepUp():input.stepDown();input.dispatchEvent(new Event('change',{bubbles:true}));}catch(_){}return;}
        const tab=event.target.closest('.ag-tabs [role=tab]'); if(tab){activateTab(tab);return;}
        if(event.target.closest('[data-ag-theme-toggle]')){theme.set(theme.get()==='dark'?'light':'dark');return;}
        if(event.target.closest('[data-ag-demo-action]')){const feedback=event.target.closest('.ag-card')?.querySelector('.ag-demo-feedback');if(feedback)feedback.textContent='Ação de demonstração concluída. Nenhum pedido foi criado.';}
        const page=event.target.closest('.ag-pagination [data-ag-page]');
        if(page){const root=page.closest('.ag-pagination'),current=Number(root.dataset.current||1),total=Number(root.dataset.total||3),target=page.dataset.agPage==='next'?Math.min(total,current+1):page.dataset.agPage==='previous'?Math.max(1,current-1):Number(page.dataset.agPage);paintPagination(root,target,total);emit('paginate',{page:target},root);}
    });
    function paintPagination(root,current,total) {
        root.dataset.current=String(current);
        root.querySelector('[data-ag-page=previous]').disabled=current===1;
        root.querySelector('[data-ag-page=next]').disabled=current===total;
        const pages=new Set([1,total]);for(let i=Math.max(1,current-2);i<=Math.min(total,current+2);i++)pages.add(i);
        const fragment=document.createDocumentFragment();let previous=0;
        for(const page of [...pages].sort((a,b)=>a-b)) {
            if(previous&&page>previous+1){const gap=document.createElement('span');gap.textContent='…';gap.setAttribute('aria-hidden','true');fragment.append(gap);}
            const button=document.createElement('button');button.type='button';button.className='ag-button'+(page===current?'':' ag-button-secondary');button.dataset.agPage=String(page);button.textContent=String(page);if(page===current)button.setAttribute('aria-current','page');fragment.append(button);previous=page;
        }
        root.querySelector('[data-ag-pages]').replaceChildren(fragment);
        root.querySelector('[data-ag-page-label]').textContent='Página '+current+' de '+total;
    }
    function activateTab(tab) { const root=tab.closest('.ag-tabs');root.querySelectorAll('[role=tab]').forEach(node=>{const selected=node===tab;node.setAttribute('aria-selected',String(selected));node.tabIndex=selected?0:-1;const panel=document.getElementById(node.getAttribute('aria-controls'));if(panel)panel.hidden=!selected;});emit('tab:changed',{id:tab.id},root); }
    document.addEventListener('keydown',event=>{const tab=event.target.closest('.ag-tabs [role=tab]');if(!tab||!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;event.preventDefault();const tabs=[...tab.closest('.ag-tabs').querySelectorAll('[role=tab]')];const index=tabs.indexOf(tab),next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(index+(event.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;tabs[next].focus();activateTab(tabs[next]);});
    document.addEventListener('archgti:content-ready',event=>{if(event.detail?.root instanceof Element)components.mount(event.detail.root);});
    const ready=()=>components.mount();if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
    window.ArchGTiMundoM=Object.freeze({version:'1.0.0',ui:Object.freeze(modal),components:Object.freeze(components),theme:Object.freeze(theme),events:Object.freeze({emit})});
})();
