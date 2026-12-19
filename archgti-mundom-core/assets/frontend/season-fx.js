/* ArchCore — efeitos do tema sazonal. Canvas único, pointer-events:none (CSS). Sem dependências.
   Neve (profundidade + vento), confete (giro), faíscas (subida com brilho) e bolhas (balanço).
   Pausa com a aba oculta; liga/desliga ao vivo com "reduzir movimento"; adapta a quantidade ao desempenho. */
(function () {
  'use strict';
  var cv = document.querySelector('canvas.acs-fx'); if (!cv || !cv.getContext) return;
  var kind = cv.getAttribute('data-fx'), ctx = cv.getContext('2d'), mq = window.matchMedia('(prefers-reduced-motion: reduce)');
  var W = 0, H = 0, dpr = 1, ps = [], raf = 0, last = 0, wind = 0, slow = 0, frames = 0, budget = 1, sprite = null, cs;
  var rnd = function (a, b) { return a + Math.random() * (b - a); };
  var col = function (n, f) { var v = (cs.getPropertyValue(n) || '').trim(); return v || f; };
  function palette() {
    cs = getComputedStyle(cv);
    return { a: col('--fx-a', '#fff'), b: col('--fx-b', '#3b7bff'), accent: col('--ac-accent', '#3b7bff'), accent2: col('--ac-accent2', '#7ea8ff'), line: col('--ac-line', '#e9bb73') };
  }
  var P = palette();
  function target() { var n = Math.round(W * H / (kind === 'snow' ? 14000 : kind === 'confetti' ? 26000 : 30000)); return Math.max(10, Math.min(kind === 'snow' ? 110 : 60, n)) * budget | 0; }
  function make(initial) {
    var p = { x: rnd(0, W), y: initial ? rnd(0, H) : rnd(-40, -4), r: 0, vy: 0, ph: rnd(0, 6.28), a: 1, c: P.a, rot: rnd(0, 6.28), vr: 0 };
    if (kind === 'snow') { var z = Math.pow(Math.random(), 1.6); p.r = 1 + z * 3.2; p.vy = 18 + z * 48; p.a = .35 + z * .55; p.sw = 8 + z * 18; }
    else if (kind === 'confetti') { p.r = rnd(4, 8); p.vy = rnd(38, 90); p.vr = rnd(-4, 4); p.sw = rnd(10, 36); p.a = .92; p.c = [P.accent, P.accent2, P.line, '#fff'][(Math.random() * 4) | 0]; }
    else if (kind === 'sparks') { p.y = initial ? rnd(0, H) : H + rnd(4, 40); p.r = rnd(1.4, 3.4); p.vy = -rnd(30, 80); p.sw = rnd(6, 22); p.a = 0; p.life = rnd(0, 1); p.c = Math.random() < .5 ? P.line : P.accent2; }
    else { p.y = initial ? rnd(0, H) : H + rnd(10, 60); p.r = rnd(6, 16); p.vy = -rnd(16, 40); p.sw = rnd(10, 26); p.a = .55; }
    return p;
  }
  function glow() { // brilho pré-renderizado: uma imagem, desenhada N vezes (mais barato que shadowBlur)
    var s = document.createElement('canvas'); s.width = s.height = 32; var g = s.getContext('2d'), r = g.createRadialGradient(16, 16, 0, 16, 16, 16);
    r.addColorStop(0, '#fff'); r.addColorStop(.25, P.line); r.addColorStop(1, 'rgba(255,255,255,0)'); g.fillStyle = r; g.fillRect(0, 0, 32, 32); return s;
  }
  function size() {
    dpr = Math.min(window.devicePixelRatio || 1, 2); W = window.innerWidth; H = window.innerHeight;
    cv.width = W * dpr; cv.height = H * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var n = target(); while (ps.length < n) ps.push(make(true)); ps.length = Math.min(ps.length, n);
  }
  function step(p, dt, t) {
    var sway = Math.sin(t * .0007 + p.ph) * p.sw * .02;
    if (kind === 'snow') { p.x += (wind * (.4 + p.r / 4) + sway * 40) * dt; p.y += p.vy * dt; }
    else if (kind === 'confetti') { p.x += (wind * .6 + Math.sin(t * .001 + p.ph) * p.sw) * dt; p.y += p.vy * dt; p.rot += p.vr * dt; }
    else if (kind === 'sparks') { p.x += Math.sin(t * .0015 + p.ph) * p.sw * dt; p.y += p.vy * dt; p.life += dt * .35; p.a = Math.max(0, Math.sin(Math.min(1, p.life % 1) * Math.PI)) * .9; }
    else { p.x += Math.sin(t * .0012 + p.ph) * p.sw * dt; p.y += p.vy * dt; }
  }
  function draw(p) {
    ctx.globalAlpha = p.a;
    if (kind === 'snow') { ctx.fillStyle = P.a; ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.2832); ctx.fill(); }
    else if (kind === 'confetti') { ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot); ctx.scale(1, Math.cos(p.rot * 1.7)); ctx.fillStyle = p.c; ctx.fillRect(-p.r / 2, -p.r, p.r, p.r * 1.8); ctx.restore(); }
    else if (kind === 'sparks') { var s = p.r * 6; ctx.drawImage(sprite, p.x - s / 2, p.y - s / 2, s, s); }
    else { ctx.strokeStyle = P.accent; ctx.lineWidth = 1.6; ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.2832); ctx.stroke(); ctx.globalAlpha = p.a * .8; ctx.strokeStyle = '#fff'; ctx.beginPath(); ctx.arc(p.x, p.y, p.r * .65, 3.6, 4.6); ctx.stroke(); }
  }
  function out(p) { return kind === 'sparks' || kind === 'bubbles' ? p.y < -40 : p.y > H + 16; }
  function frame(t) {
    raf = requestAnimationFrame(frame); var dt = Math.min(.05, (t - last) / 1000 || .016); last = t;
    wind = Math.sin(t * .0003) * 22; ctx.clearRect(0, 0, W, H);
    for (var i = 0; i < ps.length; i++) { var p = ps[i]; step(p, dt, t); if (out(p) || p.x < -20 || p.x > W + 20) { ps[i] = p = make(false); if (p.x < 0) p.x = 0; } draw(p); }
    ctx.globalAlpha = 1;
    if (dt > .034) slow++; if (++frames === 90) { if (slow > 30 && budget > .3) { budget *= .6; size(); } frames = slow = 0; } // desempenho: reduz a quantidade, nunca trava a página
  }
  function start() { if (raf || mq.matches || document.hidden) return; P = palette(); if (kind === 'sparks') sprite = glow(); size(); last = performance.now(); raf = requestAnimationFrame(frame); }
  function stop() { if (raf) cancelAnimationFrame(raf); raf = 0; ctx.clearRect(0, 0, W, H); }
  document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
  (mq.addEventListener ? mq.addEventListener('change', function () { mq.matches ? stop() : start(); }) : mq.addListener(function () { mq.matches ? stop() : start(); }));
  var rt = 0; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (raf) size(); }, 150); }, { passive: true });
  new MutationObserver(function () { P = palette(); if (kind === 'sparks') sprite = glow(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-ag-theme'] });
  start();
})();
