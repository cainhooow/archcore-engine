/* Automações e segmentos. Sem biblioteca: blocos em HTML (focáveis e legíveis) sobre ligações em SVG. */
(() => {
'use strict';
const cfg = window.AGMEFlow;
const root = document.getElementById('agme-auto');
if (!cfg || !root) return;

const W = 232, H = 88, GAPX = 290, GAPY = 130;
const ICONS = {
  trigger: 'M13 2 4 14h7l-1 8 9-12h-7z', condition: 'M3 5h18l-7 8v6l-4-2v-4z', branch: 'M6 3v12M6 9a9 9 0 0 0 9 9M18 6a3 3 0 1 0 0 .01M6 18a3 3 0 1 0 0 .01',
  delay: 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18', send: 'M3 6h18v12H3zM3 7l9 7 9-7', tag: 'M3 3h8l10 10-8 8L3 11zM8 8h.01',
  segment: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M2 21a7 7 0 0 1 14 0M17 8v6M14 11h6', stop: 'M6 6h12v12H6z', end: 'M5 12l5 5 9-10',
};

function h(tag, attrs = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v === null || v === undefined || v === false) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'value') el.value = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  el.append(...kids.flat().filter((c) => c !== null && c !== undefined && c !== false));
  return el;
}
function svg(tag, attrs = {}) {
  const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
  for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, v);
  return el;
}
function icon(type) {
  const s = svg('svg', { viewBox: '0 0 24 24', width: 20, height: 20, fill: 'none', stroke: 'currentColor', 'stroke-width': 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', class: 'agf-icon agf-i-' + type });
  s.append(svg('path', { d: ICONS[type] }));
  return s;
}
async function api(path, { method = 'GET', body, query } = {}) {
  const url = new URL(cfg.rest + path, location.href);
  for (const [k, v] of Object.entries(query || {})) url.searchParams.set(k, v);
  const res = await fetch(url, { method, credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw Object.assign(new Error(data.message || 'Não foi possível concluir.'), { status: res.status, data: data.data || {} });
  return data;
}
const btn = (label, onclick, attrs = {}) => h('button', { type: 'button', class: 'button', onclick, ...attrs }, label);
const select = (options, value, onchange, label) => h('select', { 'aria-label': label, onchange: (e) => onchange(e.target.value) }, options.map(([v, t]) => h('option', { value: v, selected: String(v) === String(value) }, t)));
const field = (label, control) => h('label', { class: 'agf-field' }, h('span', {}, label), control);
const editorUrl = (id) => cfg.editorUrl.replace('__ID__', id);
let opt; // opções carregadas uma vez
const live = h('p', { class: 'agf-msg', role: 'status', 'aria-live': 'polite' });
const say = (m) => { live.textContent = m || ''; };
const guard = (fn) => async (...a) => { try { await fn(...a); } catch (e) { say(e.message); } };

/* ---------- editor de condições (segmentos e blocos) ---------- */
function rulesEditor(group, changed, { context = false, depth = 1 } = {}) {
  const box = h('div', { class: 'agf-rules' });
  const draw = () => {
    const fields = Object.entries(opt.fields).filter(([k]) => context || (k !== 'ordered_since_start' && k !== 'segment'));
    box.replaceChildren(
      field('Combinar', select([['all', 'todas as condições (E)'], ['any', 'qualquer condição (OU)']], group.match, (v) => { group.match = v; changed(); }, 'Combinar condições')),
      ...group.rules.map((r, i) => {
        const remove = btn('×', () => { group.rules.splice(i, 1); draw(); changed(); }, { 'aria-label': 'Remover condição ' + (i + 1), class: 'button agf-x' });
        if (r.rules) return h('div', { class: 'agf-subgroup' }, rulesEditor(r, changed, { context, depth: depth + 1 }), remove);
        const def = opt.fields[r.field];
        const values = opt.values[def.type];
        let input = null;
        if (values) {
          if (!values.some(([v]) => String(v) === String(r.value))) r.value = values[0] ? values[0][0] : '';
          input = values.length ? select(values, r.value, (v) => { r.value = v; changed(); }, 'Valor') : h('em', {}, 'nada cadastrado');
        } else if (def.type !== 'none') {
          input = h('input', { type: 'text', inputmode: def.type === 'number' ? 'decimal' : 'text', value: r.value || '', 'aria-label': 'Valor', oninput: (e) => { r.value = e.target.value; changed(); } });
        }
        return h('div', { class: 'agf-rule' },
          select(fields.map(([k, d]) => [k, d.label]), r.field, (v) => { group.rules[i] = { field: v, op: Object.keys(opt.fields[v].ops)[0], value: '' }; draw(); changed(); }, 'Campo'),
          select(Object.entries(def.ops), r.op, (v) => { r.op = v; changed(); }, 'Comparação'), input,
          r.field === 'received' ? h('input', { type: 'number', min: 1, max: 730, value: r.days || 90, 'aria-label': 'Nos últimos dias', oninput: (e) => { r.days = +e.target.value; changed(); } }) : null, remove, def.help ? h('small', { class: 'agf-rule-help' }, def.help) : null);
      }),
      h('div', { class: 'agf-actions' },
        btn('+ Condição', () => { group.rules.push({ field: context ? 'ordered_since_start' : 'subscription', op: 'is', value: '' }); draw(); changed(); }),
        depth < 3 ? btn('+ Grupo', () => { group.rules.push({ match: 'any', rules: [{ field: 'subscription', op: 'is', value: 'subscribed' }] }); draw(); changed(); }) : null));
  };
  draw();
  return box;
}

/* ---------- lista de automações ---------- */
async function listView() {
  const items = await api('/workflows');
  const create = select([['', 'Fluxo em branco'], ...opt.recipes], '', () => {}, 'Modelo de automação');
  const act = (id, action) => guard(async () => {
    if (action === 'delete' && !confirm('Excluir esta automação?')) return;
    if (action === 'deactivate' && !confirm('Desativar cancela as execuções em andamento. Continuar?')) return;
    await api(`/workflows/${id}/status`, { method: 'POST', body: { action } });
    await listView();
  });
  root.replaceChildren(...[
    opt.test ? h('p', {}, h('strong', {}, 'Modo de teste: '), 'somente os endereços de teste entram nos fluxos.') : null,
    h('div', { class: 'agf-bar' }, create, btn('Criar automação', guard(async () => { const r = await api('/workflows', { method: 'POST', body: { recipe: create.value } }); location.href = editorUrl(r.id); }), { class: 'button button-primary' })),
    live,
    items.length ? h('ul', { class: 'agf-cards' }, items.map((w) => {
      const running = (w.counts.waiting || 0) + (w.counts.running || 0);
      return h('li', {},
        h('div', {}, h('a', { href: editorUrl(w.id), class: 'agf-title' }, w.name), h('span', { class: 'agf-chip agf-' + w.status }, w.published ? opt.statuses[w.status] : 'Rascunho')),
        h('p', {}, `${running} em andamento · ${w.counts.done || 0} concluída(s) · ${w.counts.stopped || 0} encerrada(s) · ${w.counts.failed || 0} com falha`),
        h('div', { class: 'agf-actions' }, h('a', { href: editorUrl(w.id), class: 'button' }, 'Editar'),
          w.status === 'active' ? btn('Pausar', act(w.id, 'pause')) : null, w.status === 'paused' ? btn('Retomar', act(w.id, 'resume')) : null,
          w.status !== 'inactive' ? btn('Desativar', act(w.id, 'deactivate')) : btn('Excluir', act(w.id, 'delete'))));
    })) : h('p', {}, 'Nenhuma automação ainda. Escolha um modelo e crie a primeira.')].filter(Boolean));
}

/* ---------- editor visual ---------- */
async function editorView() {
  let data = await api('/workflows/' + cfg.id);
  let nodes = data.definition.nodes, name = data.name, version = data.version, errors = data.errors;
  let selected = null, zoom = 1, pan = { x: 0, y: 0 }, mode = innerWidth < 783 ? 'list' : 'canvas', side = 'props';
  let notes = data.definition.notes || [], meta = data.definition.meta || {}, summaries = data.summaries || {}, marks = null, sim = null;
  const definition = () => ({ nodes, notes, meta });
  const past = [], future = [];
  let timer = null, saving = Promise.resolve(), dirty = false, last = '', blocked = false;

  const byId = (id) => nodes.find((n) => n.id === id);
  const snapshot = () => JSON.stringify({ nodes, notes, meta, name });
  last = snapshot();
  const newId = () => { let i = nodes.length + 1; while (byId('n' + i)) i++; return 'n' + i; };
  const status = h('span', { class: 'agf-status', role: 'status' }, 'Salvo');

  /* salvamento automático: um por vez, com trava de versão */
  const save = () => {
    clearTimeout(timer); timer = null;
    saving = saving.then(async () => {
      if (!dirty || blocked) return;
      dirty = false; status.textContent = 'Salvando…';
      try {
        const r = await api('/workflows/' + cfg.id, { method: 'PUT', body: { definition: definition(), name, version } });
        version = r.version; errors = r.errors; summaries = r.summaries; data.dirty = true; status.textContent = 'Rascunho salvo';
        drawCanvas(); drawProblems(); drawTop();
      } catch (e) {
        dirty = true; blocked = e.status === 409; status.textContent = 'Não salvo'; say(e.message);
      }
    });
    return saving;
  };
  const queueSave = () => { dirty = true; status.textContent = 'Alterações pendentes'; clearTimeout(timer); timer = setTimeout(save, 900); };
  addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });

  /* histórico: `typing` agrupa digitação em um só passo */
  let typingAt = 0;
  const commit = (typing = false) => {
    const now = snapshot();
    if (now === last) return;
    if (!typing || Date.now() - typingAt > 1500) { past.push(last); if (past.length > 60) past.shift(); }
    typingAt = typing ? Date.now() : 0;
    future.length = 0; last = now; queueSave(); sim?.invalidate(); drawTop();
  };
  const travel = (from, to) => {
    if (!from.length) return;
    to.push(last); last = from.pop();
    const s = JSON.parse(last); nodes = s.nodes; notes = s.notes; meta = s.meta; name = s.name;
    if (selected && !byId(selected)) selected = null;
    queueSave(); sim?.invalidate(); drawAll();
  };

  /* operações */
  const label = (n) => opt.nodes[n.type];
  // O texto do cartão vem do servidor, gerado da configuração validada; aparece após o salvamento automático.
  const summary = (n) => summaries[n.id] || 'Atualizando…';
  const defaults = (type) => ({ delay: { amount: 1, unit: 'h' }, send: { template: 0 }, tag: { action: 'add', name: '' }, segment: { action: 'add', name: '' },
    condition: { rules: { match: 'all', rules: [] } }, branch: { rules: { match: 'all', rules: [] } }, stop: { rules: { match: 'all', rules: [] } } }[type] || {});
  const portName = (port) => ({ next: 'Próximo', yes: 'Sim', no: 'Não' })[port];

  function insert(type, from, port, props) {
    if (nodes.length >= 40) { say('Limite de 40 blocos.'); return; }
    const source = from ? byId(from) : null;
    const target = source ? source[port] : '';
    const node = { id: newId(), type, props: props ? JSON.parse(JSON.stringify(props)) : defaults(type), x: source ? source.x + GAPX : 60, y: source ? source.y + (port === 'no' ? GAPY : 0) : 60 };
    for (const p of opt.ports[type]) node[p] = '';
    if (target) {
      // Inserção no meio: abre espaço para quem vem depois.
      for (const n of nodes) if (n.x >= node.x) n.x += GAPX;
      if (opt.ports[type].length) node[opt.ports[type][0]] = target;
    }
    while (nodes.some((n) => Math.abs(n.x - node.x) < W && Math.abs(n.y - node.y) < H)) node.y += GAPY;
    nodes.push(node);
    delete summaries[node.id];
    if (source) source[port] = node.id;
    selected = node.id; side = 'props'; commit(); drawAll();
  }
  function removeNode(id) {
    const n = byId(id);
    if (!n || n.type === 'trigger') return;
    const follow = n[opt.ports[n.type][0]] || '';
    for (const other of nodes) for (const p of opt.ports[other.type]) if (other[p] === id) other[p] = follow === other.id ? '' : follow;
    nodes = nodes.filter((x) => x.id !== id);
    selected = null; commit(); drawAll();
  }
  function arrange() {
    const trigger = nodes.find((n) => n.type === 'trigger');
    const depth = {};
    const walk = (id, d, seen) => { if (!id || seen.has(id) || !byId(id)) return; if (d <= (depth[id] ?? -1)) return; depth[id] = d; seen.add(id); for (const p of opt.ports[byId(id).type]) walk(byId(id)[p], d + 1, seen); seen.delete(id); };
    if (trigger) walk(trigger.id, 0, new Set());
    const rows = {};
    const first = notes.length ? 190 : 80;
    for (const n of [...nodes].sort((a, b) => a.y - b.y)) { const d = depth[n.id] ?? 0; rows[d] = rows[d] || 0; n.x = 60 + d * GAPX; n.y = first + rows[d] * GAPY; rows[d]++; }
    notes.forEach((note, i) => { note.x = 60 + i * 242; note.y = 40; });
    commit(); drawAll(); fit();
  }

  const ctx = { h, btn, select, field, api, cfg, opt, icon, say, guard, save: async () => { await save(); if (dirty) throw new Error('Salve o rascunho antes (há um conflito).'); },
    mark: (value) => { marks = value; if (mode === 'canvas') drawCanvas(); else drawList(); }, focus: (id) => focusNode(id), reveal: (id) => focusNode(id) };

  /* tela */
  const world = h('div', { class: 'agf-world' });
  const edges = svg('svg', { class: 'agf-edges', width: 1, height: 1, 'aria-hidden': 'true' });
  const canvas = h('div', { class: 'agf-canvas', tabindex: 0, role: 'group', 'aria-label': 'Fluxo visual. Use a visão em lista para editar sem arrastar.' }, world);
  const transform = () => {
    world.style.transform = `translate(${pan.x}px,${pan.y}px) scale(${zoom})`;
    canvas.style.backgroundPosition = `${pan.x}px ${pan.y}px`; canvas.style.backgroundSize = `${22 * zoom}px ${22 * zoom}px`;
  };
  const setZoom = (z, cx = canvas.clientWidth / 2, cy = canvas.clientHeight / 2) => {
    const next = Math.min(1.6, Math.max(0.35, z));
    pan = { x: cx - (cx - pan.x) * (next / zoom), y: cy - (cy - pan.y) * (next / zoom) };
    zoom = next; transform();
  };
  function fit() {
    if (!canvas.clientWidth || !nodes.length) return;
    const minX = Math.min(...nodes.map((n) => n.x), ...notes.map((n) => n.x)), minY = Math.min(...nodes.map((n) => n.y), ...notes.map((n) => n.y));
    const w = Math.max(...nodes.map((n) => n.x + W + (opt.ports[n.type].some((port) => !n[port]) ? 76 : 0))) - minX, hh = Math.max(...nodes.map((n) => n.y + H)) - minY;
    zoom = Math.max(0.55, Math.min(1, (canvas.clientWidth - 60) / w, (canvas.clientHeight - 90) / hh));
    pan = { x: Math.max(24, (canvas.clientWidth - w * zoom) / 2) - minX * zoom, y: (canvas.clientHeight - hh * zoom) / 2 - minY * zoom };
    transform();
  }
  const outPoint = (n, port) => ({ x: n.x + W, y: n.y + (port === 'next' ? H / 2 : port === 'yes' ? H * 0.28 : H * 0.72) });
  const curve = (a, b) => { const k = Math.max(50, Math.abs(b.x - a.x) / 2); return `M${a.x},${a.y} C${a.x + k},${a.y} ${b.x - k},${b.y} ${b.x},${b.y}`; };

  function drawEdges(ghost) {
    edges.replaceChildren();
    world.querySelectorAll('.agf-mid,.agf-add,.agf-wire').forEach((e) => e.remove());
    for (const n of nodes) for (const port of opt.ports[n.type]) {
      const a = outPoint(n, port), t = byId(n[port]);
      if (t) {
        const b = { x: t.x, y: t.y + H / 2 };
        const used = marks?.edges[n.id + ':' + port];
        edges.append(svg('path', { d: curve(a, b), class: 'agf-line agf-p-' + port + (used ? ' agf-' + used : '') }));
        world.append(h('div', { class: 'agf-mid', style: `left:${(a.x + b.x) / 2}px;top:${(a.y + b.y) / 2}px` },
          h('button', { type: 'button', 'aria-label': `Inserir bloco depois de ${label(n)}`, onclick: (e) => menu(e.currentTarget, n.id, port) }, '+'),
          h('button', { type: 'button', 'aria-label': `Remover ligação de ${label(n)} (${portName(port)})`, onclick: () => { n[port] = ''; commit(); drawAll(); } }, '×')));
      } else {
        edges.append(svg('path', { d: `M${a.x},${a.y} h46`, class: 'agf-line agf-open' }));
        world.append(h('button', { type: 'button', class: 'agf-add', style: `left:${a.x + 46}px;top:${a.y}px`, 'aria-label': `Nova etapa na saída ${portName(port)} de ${label(n)}`, onclick: (e) => menu(e.currentTarget, n.id, port) }, '+'));
      }
    }
    if (ghost) edges.append(svg('path', { d: curve(ghost[0], ghost[1]), class: 'agf-line agf-ghost' }));
  }

  const toWorld = (e) => { const r = canvas.getBoundingClientRect(); return { x: (e.clientX - r.left - pan.x) / zoom, y: (e.clientY - r.top - pan.y) / zoom }; };
  const drag = (move, up) => {
    const stop = (e) => { removeEventListener('pointermove', move); removeEventListener('pointerup', stop); removeEventListener('pointercancel', stop); if (up) up(e); };
    addEventListener('pointermove', move); addEventListener('pointerup', stop); addEventListener('pointercancel', stop);
  };

  function nodeCard(n) {
    const bad = errors.filter((e) => e.node === n.id);
    const mark = marks?.nodes[n.id];
    const kind = label(n) + (n.title ? ' · ' + n.title : '');
    const el = h('div', { class: `agf-node agf-t-${n.type}` + (selected === n.id ? ' is-selected' : '') + (bad.length ? ' is-bad' : '') + (mark ? ' agf-sim-' + mark : ''), style: `left:${n.x}px;top:${n.y}px`, 'data-id': n.id },
      h('button', { type: 'button', class: 'agf-body', title: n.description || summary(n), 'aria-label': `${kind}: ${summary(n)}${bad.length ? '. Com pendência' : ''}${mark ? '. ' + window.AGMEPanels.STATE[mark] : ''}`, 'aria-pressed': String(selected === n.id) },
        icon(n.type), h('span', { class: 'agf-text' }, h('small', {}, kind), h('strong', {}, summary(n))), bad.length ? h('span', { class: 'agf-warn', title: bad[0].message }, '!') : null),
      mark ? h('span', { class: 'agf-badge', 'aria-hidden': 'true' }, window.AGMEPanels.STATE[mark]) : null);
    if (n.type !== 'trigger') el.append(h('span', { class: 'agf-in', 'aria-hidden': 'true' }));
    for (const port of opt.ports[n.type]) {
      const dot = h('span', { class: 'agf-out agf-p-' + port, 'aria-hidden': 'true', title: 'Arraste até outro bloco' });
      dot.addEventListener('pointerdown', (e) => {
        e.preventDefault(); e.stopPropagation();
        const a = outPoint(n, port);
        drag((m) => drawEdges([a, toWorld(m)]), (u) => {
          const hit = document.elementFromPoint(u.clientX, u.clientY)?.closest('.agf-node');
          const t = hit && byId(hit.dataset.id);
          if (t && t.id !== n.id && t.type !== 'trigger') n[port] = t.id;
          commit(); drawAll();
        });
      });
      el.append(dot);
      if (port !== 'next') el.append(h('span', { class: 'agf-portname agf-p-' + port, 'aria-hidden': 'true' }, portName(port)));
    }
    const body = el.querySelector('.agf-body');
    body.addEventListener('pointerdown', (e) => {
      if (e.button) return;
      const start = toWorld(e), origin = { x: n.x, y: n.y };
      let moved = false;
      drag((m) => {
        const p = toWorld(m);
        if (!moved && Math.hypot(p.x - start.x, p.y - start.y) < 4) return;
        moved = true;
        n.x = Math.max(0, Math.round((origin.x + p.x - start.x) / 11) * 11);
        n.y = Math.max(0, Math.round((origin.y + p.y - start.y) / 11) * 11);
        el.style.left = n.x + 'px'; el.style.top = n.y + 'px'; drawEdges();
      }, () => { if (moved) commit(); });
    });
    body.addEventListener('click', () => { selected = n.id; if (side !== 'sim' || !sim.inspect(n.id)) { if (side !== 'sim') { side = 'props'; drawTop(); drawSide(); } } drawCanvas(); world.querySelector(`[data-id="${n.id}"] .agf-body`)?.focus({ preventScroll: true }); });
    body.addEventListener('keydown', (e) => {
      const step = { ArrowLeft: [-22, 0], ArrowRight: [22, 0], ArrowUp: [0, -22], ArrowDown: [0, 22] }[e.key];
      if (step) { e.preventDefault(); n.x = Math.max(0, n.x + step[0]); n.y = Math.max(0, n.y + step[1]); el.style.left = n.x + 'px'; el.style.top = n.y + 'px'; drawEdges(); commit(true); }
      else if (e.key === 'Delete') { e.preventDefault(); removeNode(n.id); }
    });
    return el;
  }

  /* anotações: documentação no canvas, fora da execução */
  function addNote() {
    if (notes.length >= 20) { say('Limite de 20 anotações.'); return; }
    let i = 1; while (notes.some((x) => x.id === 'a' + i)) i++;
    // Acima do fluxo, para não cobrir os blocos.
    const top = Math.min(...nodes.map((n) => n.y));
    if (top < 150) for (const n of nodes) n.y += 150 - top;
    notes.push({ id: 'a' + i, x: Math.min(...nodes.map((n) => n.x)) + (i - 1) * 242, y: Math.max(0, Math.min(...nodes.map((n) => n.y)) - 150), text: '' });
    commit(); drawAll(); fit();
    world.querySelector(`[data-note="a${i}"] textarea`)?.focus();
  }
  function noteCard(note) {
    const area = h('textarea', { maxlength: 500, rows: 3, 'aria-label': 'Texto da anotação', placeholder: 'Anotação (não é executada)', oninput: (e) => { note.text = e.target.value; commit(true); } });
    area.value = note.text;
    const grip = h('button', { type: 'button', class: 'agf-grip', 'aria-label': 'Mover anotação (use as setas)' }, 'Anotação');
    const el = h('div', { class: 'agf-note', 'data-note': note.id, style: `left:${note.x}px;top:${note.y}px` }, grip,
      h('button', { type: 'button', class: 'agf-note-x', 'aria-label': 'Excluir anotação', onclick: () => { notes = notes.filter((x) => x !== note); commit(); drawAll(); } }, '×'), area);
    const place = () => { el.style.left = note.x + 'px'; el.style.top = note.y + 'px'; };
    grip.addEventListener('pointerdown', (e) => {
      const start = toWorld(e), origin = { x: note.x, y: note.y };
      drag((m) => { const p = toWorld(m); note.x = Math.max(0, Math.round(origin.x + p.x - start.x)); note.y = Math.max(0, Math.round(origin.y + p.y - start.y)); place(); }, () => commit());
    });
    grip.addEventListener('keydown', (e) => {
      const step = { ArrowLeft: [-22, 0], ArrowRight: [22, 0], ArrowUp: [0, -22], ArrowDown: [0, 22] }[e.key];
      if (step) { e.preventDefault(); note.x = Math.max(0, note.x + step[0]); note.y = Math.max(0, note.y + step[1]); place(); commit(true); }
    });
    return el;
  }

  function drawCanvas() {
    const focused = document.activeElement?.closest?.('.agf-node')?.dataset.id;
    world.replaceChildren(edges, ...nodes.map(nodeCard), ...notes.map(noteCard));
    drawEdges();
    if (focused) world.querySelector(`[data-id="${focused}"] .agf-body`)?.focus({ preventScroll: true });
  }

  canvas.addEventListener('pointerdown', (e) => {
    if (e.target !== canvas && e.target !== world && e.target.tagName !== 'svg') return;
    closeMenu();
    const start = { x: e.clientX - pan.x, y: e.clientY - pan.y };
    drag((m) => { pan = { x: m.clientX - start.x, y: m.clientY - start.y }; transform(); });
  });
  canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const r = canvas.getBoundingClientRect();
    if (e.ctrlKey || e.metaKey) setZoom(zoom * (e.deltaY < 0 ? 1.1 : 0.9), e.clientX - r.left, e.clientY - r.top);
    else { pan = { x: pan.x - e.deltaX, y: pan.y - e.deltaY }; transform(); }
  }, { passive: false });
  // Navegação por teclado: o bloco focado nunca fica fora da área visível.
  canvas.addEventListener('focusin', (e) => {
    const n = byId(e.target.closest('.agf-node')?.dataset.id);
    canvas.scrollTop = 0; canvas.scrollLeft = 0;
    if (!n || !e.target.matches(':focus-visible')) return;
    const x = n.x * zoom + pan.x, y = n.y * zoom + pan.y;
    if (x < 0 || y < 0 || x + W * zoom > canvas.clientWidth || y + H * zoom > canvas.clientHeight) { pan = { x: canvas.clientWidth / 2 - (n.x + W / 2) * zoom, y: canvas.clientHeight / 2 - (n.y + H / 2) * zoom }; transform(); }
  });

  /* menu "nova etapa" */
  let popup = null;
  const closeMenu = () => { popup?.remove(); popup = null; };
  function menu(anchor, from, port) {
    closeMenu();
    const r = anchor.getBoundingClientRect(), base = app.getBoundingClientRect();
    popup = h('div', { class: 'agf-menu', role: 'menu', 'aria-label': 'Nova etapa', onkeydown: (e) => { if (e.key === 'Escape') { closeMenu(); anchor.focus(); } } },
      window.AGMEPanels.catalog(ctx, { onPick: (type, props) => { closeMenu(); insert(type, from, port, props); }, onNote: from ? null : () => { closeMenu(); addNote(); } }));
    app.append(popup);
    popup.style.left = Math.max(8, Math.min(r.left - base.left, base.width - popup.offsetWidth - 8)) + 'px';
    popup.style.top = Math.max(8, Math.min(r.bottom - base.top + 4, base.height - popup.offsetHeight - 8)) + 'px';
    popup.querySelector('input').focus();
  }

  /* painel lateral */
  const panel = h('aside', { class: 'agf-side', 'aria-label': 'Propriedades' });
  const changed = () => { commit(true); drawCanvas(); };

  /* Tempos prontos: o lojista escolhe numa lista, não digita números. */
  const MINUTE_PRESETS = [[15, '15 minutos'], [30, '30 minutos'], [60, '1 hora'], [120, '2 horas'], [240, '4 horas'], [720, '12 horas'], [1440, '1 dia'], [2880, '2 dias'], [4320, '3 dias'], [10080, '7 dias']];
  const presetMinutes = (cur) => MINUTE_PRESETS.some((x) => x[0] === +cur) ? MINUTE_PRESETS : [...MINUTE_PRESETS, [+cur, cur + ' minutos (atual)']].sort((a, b) => a[0] - b[0]);
  const DELAY_PRESETS = [['15:m', '15 minutos'], ['30:m', '30 minutos'], ['1:h', '1 hora'], ['2:h', '2 horas'], ['4:h', '4 horas'], ['12:h', '12 horas'], ['1:d', '1 dia'], ['2:d', '2 dias'], ['3:d', '3 dias'], ['5:d', '5 dias'], ['7:d', '7 dias'], ['14:d', '14 dias'], ['30:d', '30 dias']];
  const presetDelayValue = (p) => (p.amount || 1) + ':' + (p.unit || 'h');
  const presetDelay = (p) => DELAY_PRESETS.some((x) => x[0] === presetDelayValue(p)) ? DELAY_PRESETS : [...DELAY_PRESETS, [presetDelayValue(p), (p.amount || 1) + ' ' + ({ m: 'minutos', h: 'horas', d: 'dias' }[p.unit || 'h']) + ' (atual)']];

  function properties(n) {
    const p = n.props, out = [h('h2', {}, label(n)), window.AGMEPanels.help(ctx, n)];
    if (n.type === 'trigger') {
      out.push(field('Quando', select(Object.entries(opt.events), p.event, (v) => { p.event = v; if (v === 'cart_abandoned' || v === 'checkout_abandoned') p.minutes = p.minutes || 60; if (v === 'scheduled') Object.assign(p, { start: p.start || '', end: p.end || '', segment: p.segment || 0 }); commit(); drawCanvas(); drawSide(); }, 'Evento do gatilho')));
      if (p.event === 'cart_abandoned' || p.event === 'checkout_abandoned') out.push(field(p.event === 'checkout_abandoned' ? 'Tempo parado no checkout' : 'Tempo com o carrinho parado', select(presetMinutes(p.minutes || 60), p.minutes || 60, (v) => { p.minutes = +v; changed(); drawCanvas(); }, 'Tempo parado')), h('p', { class: 'agf-hint' }, p.event === 'checkout_abandoned' ? 'Somente clientes com conta, que já são contatos e autorizaram promoções. Sai do fluxo quando há pedido, pagamento ou pedido de apagamento. Compras vencem: nada é enviado depois de comprar.' : 'Somente clientes com conta, que já são contatos e autorizaram promoções. A recuperação para quando há um pedido.'));
      if (p.event === 'scheduled') out.push(
        field('Início', h('input', { type: 'datetime-local', value: p.start || '', onchange: (e) => { p.start = e.target.value; changed(); } })),
        field('Fim', h('input', { type: 'datetime-local', value: p.end || '', onchange: (e) => { p.end = e.target.value; changed(); } })),
        field('Segmento que recebe', select([[0, 'Escolha…'], ...opt.values.segment], p.segment, (v) => { p.segment = +v; changed(); }, 'Segmento')));
    }
    if (n.type === 'delay') out.push(field('Aguardar', select(presetDelay(p), presetDelayValue(p), (v) => { const [amount, unit] = v.split(':'); p.amount = +amount; p.unit = unit; changed(); drawCanvas(); }, 'Tempo de espera')));
    if (n.type === 'send') out.push(field('Modelo de e-mail', select([[0, 'Escolha…'], ...opt.templates], p.template, (v) => { p.template = +v; changed(); drawSide(); }, 'Modelo')),
      h('p', {}, h('a', { href: cfg.templatesUrl, target: '_blank', rel: 'noopener' }, 'Abrir modelos de e-mail')), h('p', { class: 'agf-hint' }, 'O conteúdo é copiado na publicação. Antes de cada envio a autorização é conferida de novo.'));
    if (n.type === 'tag' || n.type === 'segment') out.push(field('Ação', select([['add', 'Adicionar'], ['remove', 'Remover']], p.action, (v) => { p.action = v; changed(); }, 'Ação')),
      field(n.type === 'tag' ? 'Etiqueta' : 'Nome da lista', h('input', { type: 'text', maxlength: 150, value: p.name || '', oninput: (e) => { p.name = e.target.value; changed(); } })));
    if (p.rules) out.push(h('p', { class: 'agf-hint' }, { condition: 'Continua somente se for verdadeira.', branch: 'Segue por "Sim" ou "Não".', stop: 'Encerra o fluxo se for verdadeira.' }[n.type]), rulesEditor(p.rules, changed, { context: true }));
    const targets = [['', '(sem ligação)'], ...nodes.filter((x) => x.id !== n.id && x.type !== 'trigger').map((x) => [x.id, `${label(x)}: ${summary(x)} (${x.id.slice(1)})`])];
    if (opt.ports[n.type].length) out.push(h('h3', {}, 'Ligações'));
    for (const port of opt.ports[n.type]) out.push(field(portName(port) + ' →', select(targets, n[port], (v) => { n[port] = v; commit(); drawCanvas(); drawSide(); }, 'Destino: ' + portName(port))),
      n[port] ? null : select([['', 'Criar nova etapa…'], ...Object.entries(opt.nodes).filter(([t]) => t !== 'trigger')], '', (t) => { if (t) insert(t, n.id, port); }, 'Criar nova etapa em ' + portName(port)));
    for (const e of errors.filter((x) => x.node === n.id)) out.push(h('p', { class: 'agf-error' }, e.message));
    const own = (key, text, max, area) => {
      const control = h(area ? 'textarea' : 'input', { maxlength: max, rows: area ? 2 : null, type: area ? null : 'text', oninput: (e) => { n[key] = e.target.value; changed(); } });
      control.value = n[key] || '';
      return field(text, control);
    };
    out.push(h('details', { open: (n.title || n.description || n.note) ? true : null }, h('summary', {}, 'Suas anotações sobre este bloco'),
      own('title', 'Título', 80), own('description', 'Descrição', 300, true), own('note', 'Nota interna', 1000, true)));
    if (n.type !== 'trigger') out.push(h('p', {}, btn('Excluir bloco', () => removeNode(n.id))));
    return out;
  }

  async function historyPanel() {
    data = await api('/workflows/' + cfg.id);
    return [h('h2', {}, 'Versões'), h('ul', { class: 'agf-history' }, data.revisions.map((r) => h('li', {},
      h('span', {}, `${r.when} · ${r.type === 'published' ? 'publicada' : 'rascunho'}${r.current ? ' (em uso)' : ''}`),
      btn('Restaurar', guard(async () => {
        await save();
        const d = await api(`/workflows/${cfg.id}/restore`, { method: 'POST', body: { revision: r.id, version } });
        past.push(last); nodes = d.definition.nodes; notes = d.definition.notes || []; meta = d.definition.meta || {}; summaries = d.summaries; version = d.version; errors = d.errors; last = snapshot(); selected = null; sim.invalidate(); say('Versão restaurada no rascunho.'); drawAll();
      })))))];
  }

  async function executionsPanel(page = 1) {
    const r = await api(`/workflows/${cfg.id}/executions`, { query: { page } });
    const act = (id, action) => guard(async () => { await api('/executions/' + id, { method: 'POST', body: { action } }); side = 'executions'; await drawSide(); });
    return [h('h2', {}, 'Execuções por contato'), r.items.length ? h('ul', { class: 'agf-history' }, r.items.map((x) => {
      const log = h('ol', {});
      return h('li', {}, h('span', {}, h('strong', {}, x.email), h('br'), `${x.label} · ${x.started}${x.next ? ' · próximo passo ' + x.next : ''}${x.detail ? ' · ' + x.detail : ''}`),
        h('details', { ontoggle: guard(async (e) => { if (e.target.open && !log.children.length) log.append(...(await api('/executions/' + x.id)).map((s) => h('li', {}, `${s.when} · ${s.step}: ${s.result}`))); }) }, h('summary', {}, 'Histórico'), log),
        h('div', { class: 'agf-actions' }, x.status === 'waiting' ? btn('Pausar', act(x.id, 'pause')) : null, x.status === 'paused' ? btn('Retomar', act(x.id, 'resume')) : null,
          ['waiting', 'paused', 'running'].includes(x.status) ? btn('Cancelar', act(x.id, 'cancel')) : null));
    })) : h('p', {}, 'Nenhuma execução ainda.'),
    h('div', { class: 'agf-actions' }, page > 1 ? btn('Anteriores', guard(async () => panel.replaceChildren(...await executionsPanel(page - 1)))) : null, r.more ? btn('Próximas', guard(async () => panel.replaceChildren(...await executionsPanel(page + 1)))) : null)];
  }

  function flowProperties() {
    const own = (key, text) => {
      const control = h('textarea', { maxlength: 1000, rows: 2, oninput: (e) => { meta = { ...meta, [key]: e.target.value }; commit(true); } });
      control.value = meta[key] || '';
      return field(text, control);
    };
    return [h('h2', {}, 'Propriedades'), h('p', { class: 'agf-hint' }, 'Selecione um bloco. Arraste o fundo para navegar; Ctrl + rolagem aproxima; setas movem o bloco focado.'),
      h('h3', {}, 'Sobre este fluxo'), own('objective', 'Objetivo'), own('instructions', 'Instruções de operação'), own('outcome', 'Resultado esperado')];
  }

  let sideRequest = 0;
  async function drawSide() {
    const n = byId(selected), request = ++sideRequest;
    stage.classList.toggle('agf-wide', side === 'sim');
    try {
      if (side === 'sim') {
        panel.replaceChildren(sim.el);
        if (!sim.el.children.length) await sim.open();
        return;
      }
      const content = side === 'history' ? await historyPanel() : side === 'executions' ? await executionsPanel()
        : side === 'diagnostics' ? await window.AGMEPanels.diagnostics(ctx) : side === 'explain' ? await window.AGMEPanels.explain(ctx)
          : n ? properties(n) : flowProperties();
      // Uma resposta atrasada não substitui o painel escolhido depois.
      if (request === sideRequest) panel.replaceChildren(...content.filter(Boolean));
    } catch (e) { say(e.message); }
  }
  function choose(mode_) {
    if (side === 'sim' && mode_ !== 'sim') sim.close();
    side = mode_;
    // Na simulação, destaque é só do trace.
    if (side === 'sim' && selected) { selected = null; if (mode === 'canvas') drawCanvas(); else drawList(); }
    if (side === 'sim') sim.el.replaceChildren();
    drawTop(); drawSide();
    // A largura da área de trabalho muda com o painel largo.
    if (mode === 'canvas') requestAnimationFrame(fit);
    if (innerWidth < 961 && side !== 'props') panel.scrollIntoView({ block: 'start' });
  }
  function focusNode(id) {
    const n = byId(id);
    if (!n) return;
    selected = id;
    if (mode === 'canvas') {
      pan = { x: canvas.clientWidth / 2 - (n.x + W / 2) * zoom, y: canvas.clientHeight / 2 - (n.y + H / 2) * zoom };
      transform(); drawCanvas(); world.querySelector(`[data-id="${id}"] .agf-body`)?.focus({ preventScroll: true });
    } else drawList();
  }

  /* visão em lista: mesma edição sem ponteiro */
  const list = h('ol', { class: 'agf-list' });
  function drawList() {
    list.replaceChildren(...[...nodes].sort((a, b) => a.x - b.x || a.y - b.y).map((n) => h('li', {},
      h('button', { type: 'button', class: 'agf-row' + (selected === n.id ? ' is-selected' : '') + (marks?.nodes[n.id] ? ' agf-sim-' + marks.nodes[n.id] : ''), onclick: () => { selected = n.id; if (side === 'sim') { sim.inspect(n.id); drawList(); return; } side = 'props'; drawTop(); drawList(); drawSide(); panel.querySelector('select,input')?.focus(); } },
        icon(n.type), h('span', { class: 'agf-text' }, h('small', {}, `${n.id.slice(1)} · ${label(n)}${n.title ? ' · ' + n.title : ''}`), h('strong', {}, summary(n)),
          marks?.nodes[n.id] ? h('span', { class: 'agf-state' }, window.AGMEPanels.STATE[marks.nodes[n.id]]) : null,
          h('span', {}, opt.ports[n.type].map((p) => `${portName(p)} → ${n[p] ? n[p].slice(1) : 'sem ligação'}`).join(' · ')))))));
  }

  const problems = h('div', { class: 'agf-problems' });
  function drawProblems() {
    problems.replaceChildren(errors.length ? h('details', {}, h('summary', {}, `${errors.length} pendência(s) para publicar`), h('ul', {}, errors.map((e) => h('li', {}, e.node ? btn(e.message, () => { choose('props'); focusNode(e.node); drawSide(); }, { class: 'button-link' }) : e.message)))) : h('span', {}, 'Fluxo pronto para publicar.'));
  }

  const top = h('div', { class: 'agf-bar' });
  const setStatus = (action) => guard(async () => {
    const body = { action };
    if (action === 'deactivate' && !confirm('Desativar cancela as execuções em andamento. Continuar?')) return;
    try { await api(`/workflows/${cfg.id}/status`, { method: 'POST', body }); } catch (e) {
      if (!e.data.count || !confirm(`${e.message} Ativar agora?`)) throw e;
      await api(`/workflows/${cfg.id}/status`, { method: 'POST', body: { ...body, confirmed: e.data.count } });
    }
    data = await api('/workflows/' + cfg.id); say('Situação atualizada.'); drawTop();
  });
  function drawTop() {
    if (top.contains(document.activeElement) && document.activeElement.tagName === 'INPUT') return;
    const toggle = (value, text) => btn(text, () => choose(side === value && value !== 'props' ? 'props' : value), { 'aria-pressed': String(side === value) });
    top.replaceChildren(...[
      h('a', { href: cfg.listUrl, class: 'button' }, '← Automações'),
      h('input', { type: 'text', class: 'agf-name', value: name, maxlength: 150, 'aria-label': 'Nome da automação', oninput: (e) => { name = e.target.value; commit(true); } }),
      h('span', { class: 'agf-chip agf-' + data.status }, data.published ? opt.statuses[data.status] : 'Rascunho'), status,
      btn('Desfazer', () => travel(past, future), { disabled: !past.length }), btn('Refazer', () => travel(future, past), { disabled: !future.length }),
      btn(mode === 'canvas' ? 'Ver em lista' : 'Ver o fluxo', () => { mode = mode === 'canvas' ? 'list' : 'canvas'; drawAll(); if (mode === 'canvas') fit(); }),
      h('span', { class: 'agf-tabs', role: 'group', 'aria-label': 'Modos do editor' }, toggle('props', 'Editar'), toggle('sim', 'Simular'), toggle('diagnostics', 'Diagnóstico'), toggle('explain', 'Entenda esta automação'), toggle('history', 'Versões'), toggle('executions', 'Execuções')),
      btn('Publicar', guard(async () => {
        await save();
        try { data = await api(`/workflows/${cfg.id}/publish`, { method: 'POST' }); say(data.status === 'inactive' ? 'Publicado. Ative quando quiser que comece.' : 'Publicado. Execuções em andamento seguem a versão em que começaram.'); }
        catch (e) { if (e.data.errors) { errors = e.data.errors; drawCanvas(); drawProblems(); } throw e; }
        drawTop();
      }), { class: 'button button-primary' }),
      data.status === 'inactive' && data.published ? btn('Ativar', setStatus('activate')) : null,
      data.status === 'active' ? btn('Pausar', setStatus('pause')) : null, data.status === 'paused' ? btn('Retomar', setStatus('resume')) : null,
      data.status !== 'inactive' ? btn('Desativar', setStatus('deactivate')) : null].filter(Boolean));
  }

  const zoomBar = h('div', { class: 'agf-zoom' }, btn('−', () => setZoom(zoom / 1.2), { 'aria-label': 'Afastar' }), btn('+', () => setZoom(zoom * 1.2), { 'aria-label': 'Aproximar' }), btn('Enquadrar', () => fit()), btn('Organizar', arrange),
    btn('+ Nova etapa', (e) => menu(e.currentTarget, null, null)));
  const stage = h('div', { class: 'agf-stage' });
  const app = h('div', { class: 'agf-app' }, top, live, stage, problems);
  function drawAll() {
    closeMenu();
    stage.replaceChildren(mode === 'canvas' ? h('div', { class: 'agf-center' }, canvas, zoomBar) : h('div', { class: 'agf-center' }, list), panel);
    if (mode === 'canvas') drawCanvas(); else drawList();
    drawTop(); drawProblems(); drawSide();
  }
  app.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey) || /INPUT|TEXTAREA/.test(e.target.tagName)) return;
    const k = e.key.toLowerCase();
    if (k === 'z' && !e.shiftKey) { e.preventDefault(); travel(past, future); } else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); travel(future, past); }
  });
  root.replaceChildren(app);
  sim = window.AGMEPanels.simulator(ctx);
  drawAll(); fit();
}

/* ---------- segmentos ---------- */
async function segmentsView() {
  let current = { id: 0, name: '', rules: { match: 'all', rules: [{ field: 'subscription', op: 'is', value: 'subscribed' }] } };
  const result = h('div', { class: 'agf-preview', 'aria-live': 'polite' });
  const preview = guard(async (page = 1) => {
    const r = await api('/segments/preview', { method: 'POST', body: { rules: current.rules, page } });
    result.replaceChildren(h('p', {}, h('strong', {}, `${r.total} contato(s)`), ` · ${r.eligible} podem receber promoções agora${r.truncated ? ' (contagem parcial)' : ''}`),
      h('ul', { class: 'agf-history' }, r.items.map((c) => h('li', {}, h('span', {}, c.email + (c.name ? ' · ' + c.name : '')), h('em', {}, c.eligible ? 'pode receber' : 'não recebe')))),
      h('div', { class: 'agf-actions' }, page > 1 ? btn('Anteriores', () => preview(page - 1)) : null, page * 25 < r.total ? btn('Próximos', () => preview(page + 1)) : null));
  });
  const draw = async () => {
    const items = await api('/segments');
    root.replaceChildren(
      h('div', { class: 'agf-segments' },
        h('div', {}, h('h2', {}, 'Segmentos salvos'), btn('Novo segmento', () => { current = { id: 0, name: '', rules: { match: 'all', rules: [] } }; result.replaceChildren(); draw(); }),
          h('ul', { class: 'agf-history' }, items.map((s) => h('li', {}, btn(s.name, guard(async () => { current = await api('/segments/' + s.id); await draw(); preview(); }), { class: 'button-link', 'aria-current': String(current.id === s.id) }),
            btn('Excluir', guard(async () => { if (!confirm('Excluir o segmento "' + s.name + '"?')) return; await api('/segments/' + s.id, { method: 'DELETE' }); if (current.id === s.id) current.id = 0; opt.values.segment = opt.values.segment.filter(([v]) => +v !== s.id); await draw(); })))))),
        h('div', {}, h('h2', {}, current.id ? 'Editar segmento' : 'Novo segmento'),
          field('Nome', h('input', { type: 'text', maxlength: 100, value: current.name, oninput: (e) => { current.name = e.target.value; } })),
          rulesEditor(current.rules, () => result.replaceChildren(h('p', { class: 'agf-hint' }, 'Condições alteradas. Veja os contatos novamente.'))),
          h('div', { class: 'agf-actions' }, btn('Ver contatos', () => preview()), btn('Salvar segmento', guard(async () => { current.id = (await api('/segments', { method: 'POST', body: current })).id; say('Segmento salvo. Ele já aparece nos destinatários das campanhas.'); await draw(); }), { class: 'button button-primary' })),
          live, result)));
  };
  await draw();
}

guard(async () => {
  opt = await api('/automation/options');
  if (root.dataset.view === 'segments') await segmentsView();
  else if (cfg.id) await editorView();
  else await listView();
})().then(() => { if (live.textContent && !root.contains(live)) root.replaceChildren(live); });
})();
