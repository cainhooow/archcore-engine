/* Tempo visível e etapa do checkout. Não lê campos, teclas, textos nem endereços. */
(function () {
  var c = window.agceCheckout; if (!c || !c.beat) return;
  var visible = document.visibilityState === 'visible', step = '', since = Date.now(), active = false, touched = false, pending = 0, n = 0;
  var tab = Math.random().toString(36).slice(2, 8);
  function current() {
    var m = (document.body.className.match(/fc-checkout-step-current--([a-z0-9_-]+)/) || [])[1] || '';
    return c.steps.indexOf(m) > -1 ? m : (c.steps.indexOf(step) > -1 ? step : '');
  }
  function slice() { var now = Date.now(), d = visible ? Math.min(now - since, 120000) : 0; since = now; return d; }
  function send(slow) {
    var body = JSON.stringify({ b: tab + (++n).toString(36) + Date.now().toString(36).slice(-4), s: step, v: pending + slice(), i: touched ? 1 : 0, slow: slow ? 1 : 0 });
    pending = 0; touched = false;
    if (navigator.sendBeacon) navigator.sendBeacon(c.beat, new Blob([body], { type: 'application/json' }));
    else fetch(c.beat, { method: 'POST', body: body, keepalive: true, headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin' });
  }
  function change() { var s = current(); if (s !== step) { var prev = step; if (prev) send(false); step = s; since = Date.now(); } }
  ['click', 'keydown', 'touchstart', 'change'].forEach(function (e) { document.addEventListener(e, function () { touched = true; }, { passive: true, capture: true }); });
  new MutationObserver(change).observe(document.body, { attributes: true, attributeFilter: ['class'] });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { if (visible) send(false); visible = false; } else { visible = true; since = Date.now(); } });
  window.addEventListener('pagehide', function () { send(false); });
  setInterval(function () { if (document.visibilityState === 'visible') send(false); }, 20000);
  if (window.jQuery) jQuery(document.body).on('checkout_error', function () { touched = true; });
  step = current(); send(false);
})();

/* Pergunta voluntária: cartão pequeno, dispensável, fora do fluxo; só envia uma categoria fixa. */
(function () {
  var c = window.agceCheckout; if (!c || !c.ask || !c.labels || sessionStorage.getItem('agce_fb')) return;
  var box = document.createElement('div');
  box.setAttribute('role', 'region'); box.setAttribute('aria-label', c.title);
  box.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;max-width:420px;z-index:99990;background:#fff;color:#111;border:1px solid #ddd;border-radius:12px;padding:14px;box-shadow:0 6px 24px rgba(0,0,0,.18);font:14px/1.4 system-ui,sans-serif';
  var h = document.createElement('p'); h.textContent = c.title; h.style.cssText = 'margin:0 0 10px;font-weight:600;color:#111';
  box.appendChild(h);
  var row = document.createElement('div'); row.style.cssText = 'display:grid;grid-template-columns:1fr 1fr;gap:8px';
  function done() { sessionStorage.setItem('agce_fb', '1'); box.remove(); }
  function btn(text, fn) { var b = document.createElement('button'); b.type = 'button'; b.textContent = text; b.style.cssText = 'min-height:40px;padding:6px 8px;border:1px solid #bbb;border-radius:8px;background:#fff;color:#111;font:inherit;cursor:pointer'; b.addEventListener('click', fn); return b; }
  Object.keys(c.labels).forEach(function (k) {
    row.appendChild(btn(c.labels[k], function () {
      fetch(c.reason, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ reason: k }), keepalive: true });
      done();
    }));
  });
  row.appendChild(btn(c.close, done));
  box.appendChild(row); document.body.appendChild(box);
})();
