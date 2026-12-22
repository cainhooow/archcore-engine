// Simulação do api.js: o campo só recebe valor quando o teste libera (window.__release) e perde ao expirar (window.__expire).
export const STUB = `(()=>{let n=0;const els={};
const val=(o)=>'ok-'+o.action+'-'+Date.now()+'-'+(++n);
window.__release=()=>{for(const id in els){const {el,o}=els[id];el.querySelector('input').value=val(o);o.callback&&o.callback()}};
window.__expire=()=>{for(const id in els){const {el,o}=els[id];el.querySelector('input').value='';o['expired-callback']&&o['expired-callback']()}};
window.__fail=()=>{for(const id in els){const {el,o}=els[id];o['error-callback']&&o['error-callback']()}};
window.turnstile={render(el,o){const id='w'+(++n);els[id]={el,o};el.innerHTML='<input type="hidden" name="'+(o['response-field-name']||'cf-turnstile-response')+'" value="">';return id},reset(id){if(els[id]){els[id].el.querySelector('input').value=''}}};
window.agTurnstileReady&&window.agTurnstileReady();})();`;
