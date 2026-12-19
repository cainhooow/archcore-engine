// Editor de produto: seções agrupadas e lista do que falta para vender. Só lê os campos nativos; não grava nada.
(()=>{'use strict';
const GROUPS=[['Essencial',['information','description','pricing','inventory','media','taxonomy']],['Opções e entrega',['attributes','variations','shipping','related']],['Publicação e avançado',['publication','integrations','advanced']]];
const q=s=>document.querySelector(s),el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};
function build(nav){
 const list=nav.querySelector('.ap-product-nav-list'),button=id=>list.querySelector(`[data-section="${id}"]`);
 GROUPS.forEach(([title,ids])=>{const found=ids.map(button).filter(Boolean);if(!found.length)return;list.append(el('span','ap-product-nav-title',title),...found);});
 const card=el('section','ap-product-check'),items=el('ul'),summary=el('p');card.setAttribute('aria-label','Pronto para vender');card.append(el('h2','','Pronto para vender?'),summary,items);const grid=nav.closest('.ap-product-grid')||nav.parentElement;(grid.closest('form')?grid.closest('#poststuff')||grid:grid).before(card);
 // Produto com variações não tem preço próprio: a seção Preços explica onde ajustar, em vez de ficar em branco.
 const pricing=document.querySelector('.ap-product-stage #general_product_data')?.closest('.ap-product-section-body');
 if(pricing){const note=el('p','ap-variable-price','Este produto tem variações: o preço é definido em cada variação (tamanho, cor).'),go=el('button','ap-button button button-primary','Ajustar preços nas variações');go.type='button';go.addEventListener('click',()=>button('variations')?.click());note.append(go);pricing.prepend(note);const sync=()=>{note.hidden=q('#product-type')?.value!=='variable';};q('#product-type')?.addEventListener('change',sync);sync();}
 const value=s=>String(q(s)?.value||'').trim();
 const checks=()=>{
  const variable=value('#product-type')==='variable',text=window.tinymce?.get('content')&&!window.tinymce.get('content').isHidden()?window.tinymce.get('content').getContent({format:'text'}).trim():value('#content');
  return [['Nome',value('#title')!=='','information'],
   variable?['Conferir preço e estoque das variações',null,'variations']:['Preço',value('#_regular_price')!=='','pricing'],
   ['Foto principal',Number(value('#_thumbnail_id'))>0,'media'],
   ['Descrição',text!=='','description'],
   ['Categoria',[...document.querySelectorAll('#product_catchecklist input:checked')].some(i=>!/^\s*(uncategorized|sem categoria)\s*$/i.test(i.parentElement.textContent)),'taxonomy']].filter(Boolean);
 };
 let signature='';
 const paint=()=>{const result=checks(),next=JSON.stringify(result);if(next===signature)return;signature=next;const missing=result.filter(r=>r[1]===false).length;summary.textContent=missing?`Falta preencher ${missing} item(ns).`:(result.some(r=>r[1]===null)?'Confira as variações antes de publicar.':'Os itens principais estão preenchidos.');items.replaceChildren(...result.map(([label,done,section])=>{const li=el('li'),b=el('button',done===null?'is-review':done?'is-done':'is-missing',(done===null?'Conferir: ':done?'✓ ':'Falta: ')+label);b.type='button';b.addEventListener('click',()=>button(section)?.click());li.append(b);return li;}));};
 paint();document.addEventListener('input',paint);document.addEventListener('change',paint);
 document.addEventListener('ap-product-editor-change',paint);
 const photo=q('#postimagediv');if(photo)new MutationObserver(paint).observe(photo,{childList:true,subtree:true});
}
const ready=()=>{const nav=q('.ap-product-nav');if(!nav)return false;build(nav);return true;};
if(!ready()){const watch=new MutationObserver(()=>{if(ready())watch.disconnect();});watch.observe(document.body,{childList:true,subtree:true});setTimeout(()=>watch.disconnect(),15000);}
})();
